<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderLine;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\SalesOrderLine;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Delivery orders. Units are picked FIFO (reserved for this order/project
 * first), or by serial number. Drop-ship DOs create units straight from the
 * supplier PO without touching stock on hand.
 */
class DeliveryService
{
    public function __construct(private DocumentNumber $numbers) {}

    /** Amount that the payment terms require before delivery, and what is paid. */
    public function prepaymentStatus(SalesOrder $order): array
    {
        $required = (float) $order->paymentTerms->whereIn('trigger', ['order', 'before_delivery'])->sum('amount');
        // Count settled invoices at their gross value (tax withheld by the customer counts as paid).
        $paid = $order->invoices()->whereNotIn('status', ['cancelled', 'converted'])->get()
            ->sum(fn ($i) => (float) $i->expected_payment > 0 ? (float) $i->total * min(1, (float) $i->paid_amount / (float) $i->expected_payment) : 0);

        return ['required' => $required, 'paid' => $paid, 'ok' => $paid + 1 >= $required];
    }

    /**
     * @param  array  $lines  [sales_order_line_id => ['qty' => n, 'serials' => [...]]]
     */
    public function create(SalesOrder $order, array $header, array $lines, User $user): DeliveryOrder
    {
        $order->loadMissing('paymentTerms', 'customer', 'project');
        $dropShip = ! empty($header['purchase_order_id']);
        $po = $dropShip ? PurchaseOrder::with('lines')->findOrFail($header['purchase_order_id']) : null;
        if ($po && ! $po->is_drop_ship) {
            throw ValidationException::withMessages(['purchase_order_id' => __('This supplier PO is not a drop-ship PO.')]);
        }
        if ($po && ! in_array($po->status, ['approved', 'sent', 'partial'], true)) {
            throw ValidationException::withMessages(['purchase_order_id' => __('The supplier PO must be approved first.')]);
        }

        $pre = $this->prepaymentStatus($order);
        $override = ! empty($header['unpaid_override']);
        if (! $pre['ok'] && ! $override) {
            throw ValidationException::withMessages(['unpaid_override' => __('Payment before delivery is not complete (:paid of :req). A superuser must tick "override".', ['paid' => idr($pre['paid']), 'req' => idr($pre['required'])])]);
        }
        if ($override && ! $user->isSuperuser()) {
            throw ValidationException::withMessages(['unpaid_override' => __('Only a superuser can override the payment check.')]);
        }

        return DB::transaction(function () use ($order, $header, $lines, $user, $po, $override) {
            $site = ! empty($header['site_id']) ? $order->customer->sites()->find($header['site_id']) : $order->site;
            $do = DeliveryOrder::create([
                'customer_id' => $order->customer_id,
                'sales_order_id' => $order->id,
                'project_id' => $order->project_id,
                'site_id' => $site?->id,
                'sold_to' => $order->bill_to ?? $order->customer->billToSnapshot(),
                'deliver_to' => $site ? ['name' => $site->name, 'address' => $site->address, 'pic' => $site->pic_name, 'phone' => $site->pic_phone] : null,
                'date' => $header['date'],
                'method' => $po ? 'drop_ship' : ($header['method'] ?? 'direct'),
                'courier_ref' => $header['courier_ref'] ?? null,
                'is_drop_ship' => (bool) $po,
                'purchase_order_id' => $po?->id,
                'status' => 'draft',
                'unpaid_override' => $override,
                'notes' => $header['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            $belowCost = [];
            $any = false;
            foreach ($lines as $soLineId => $data) {
                $qty = (float) ($data['qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                /** @var SalesOrderLine $soLine */
                $soLine = $order->lines()->lockForUpdate()->findOrFail($soLineId);
                if ($soLine->item_group !== 'product') {
                    continue;
                }
                if ($qty > $soLine->qtyOutstanding() + 0.0001) {
                    throw ValidationException::withMessages(["lines.$soLineId.qty" => __(':part: more than outstanding (:n).', ['part' => $soLine->part_no ?? $soLine->description, 'n' => +$soLine->qtyOutstanding()])]);
                }
                $serials = array_values(array_filter(array_map('trim', is_array($data['serials'] ?? null) ? $data['serials'] : preg_split('/[\s,;]+/', (string) ($data['serials'] ?? '')))));

                $doLine = $do->lines()->create([
                    'sales_order_line_id' => $soLine->id, 'product_id' => $soLine->product_id, 'part_no' => $soLine->part_no,
                    'description' => $soLine->description, 'qty' => $qty, 'uom' => $soLine->uom,
                ]);

                $units = $po ? $this->dropShipUnits($po, $soLine, $doLine, $qty, $serials, $user)
                             : $this->pick($order, $soLine, $doLine, $qty, $serials);
                $cost = $units->sum(fn ($u) => (float) $u->unit_cost * (float) $u->qty);
                $doLine->update(['cost_total' => $cost]);

                $netUnitPrice = (float) $soLine->line_total / max((float) $soLine->qty, 0.0001);
                if ($cost > 0 && $netUnitPrice * $qty < $cost - 0.5) {
                    $belowCost[] = ($soLine->part_no ?? $soLine->description).': '.idr($netUnitPrice * $qty).' < '.idr($cost);
                }
                $any = true;
            }
            if (! $any) {
                throw ValidationException::withMessages(['lines' => __('Enter the quantity to deliver on at least one product line.')]);
            }

            if ($belowCost && ! $user->isSuperuser()) {
                $do->update(['status' => 'pending_approval']);
                ApprovalRequest::create([
                    'type' => 'do_below_cost', 'approvable_type' => $do->getMorphClass(), 'approvable_id' => $do->id,
                    'requested_by' => $user->id, 'status' => 'pending', 'reason' => __('Selling below cost').': '.implode('; ', $belowCost),
                ]);

                return $do;
            }
            $do->update(['below_cost_approved' => (bool) $belowCost]);

            return $this->issue($do, $user);
        });
    }

    /** Pick units for a DO line: by serial or FIFO. Picked units are linked to the DO line. */
    private function pick(SalesOrder $order, SalesOrderLine $soLine, DeliveryOrderLine $doLine, float $qty, array $serials): Collection
    {
        $product = $soLine->product;
        if (! $product) {
            throw ValidationException::withMessages(["lines.{$soLine->id}.qty" => __(':part: not in the product list, so it cannot come from stock.', ['part' => $soLine->part_no ?? $soLine->description])]);
        }
        $pool = StockUnit::where('product_id', $product->id)->whereNull('delivery_order_line_id')->where('is_demo', false)
            ->where(function ($w) use ($order, $soLine) {
                $w->where('status', 'in_stock')
                    ->orWhere(fn ($r) => $r->where('status', 'reserved')->where('reserved_sales_order_line_id', $soLine->id))
                    ->when($order->project_id, fn ($x) => $x->orWhere(fn ($r) => $r->where('status', 'reserved')->whereNull('reserved_sales_order_line_id')->where('reserved_project_id', $order->project_id)));
            })
            ->orderByRaw('case when reserved_sales_order_line_id = ? then 0 when reserved_project_id is not null then 1 else 2 end', [$soLine->id])
            ->orderBy('received_date')->orderBy('id')->lockForUpdate();

        if ($product->is_serial_tracked) {
            if (floor($qty) != $qty) {
                throw ValidationException::withMessages(["lines.{$soLine->id}.qty" => __(':part: whole units only.', ['part' => $product->part_no])]);
            }
            if ($serials) {
                if (count($serials) !== (int) $qty || count(array_unique($serials)) !== count($serials)) {
                    throw ValidationException::withMessages(["lines.{$soLine->id}.serials" => __(':part: enter exactly :n different serial numbers, or leave empty to pick automatically.', ['part' => $product->part_no, 'n' => +$qty])]);
                }
                $units = (clone $pool)->whereIn('serial_no', $serials)->get();
                $missing = array_diff($serials, $units->pluck('serial_no')->all());
                if ($missing) {
                    throw ValidationException::withMessages(["lines.{$soLine->id}.serials" => __('Not available for this order: :serials', ['serials' => implode(', ', $missing)])]);
                }
            } else {
                $units = (clone $pool)->limit((int) $qty)->get();
                if ($units->count() < $qty) {
                    throw ValidationException::withMessages(["lines.{$soLine->id}.qty" => __(':part: only :n unit(s) available.', ['part' => $product->part_no, 'n' => $units->count()])]);
                }
            }
            $units->each->update(['delivery_order_line_id' => $doLine->id]);

            return $units;
        }

        // Lots: take FIFO, split the last lot.
        $need = $qty;
        $picked = collect();
        foreach ((clone $pool)->get() as $lot) {
            if ($need <= 0) {
                break;
            }
            $take = min($need, (float) $lot->qty);
            if ($take < (float) $lot->qty) {
                $lot->update(['qty' => (float) $lot->qty - $take]);
                $lot = $lot->replicate()->fill(['qty' => $take]);
                $lot->save();
            }
            $lot->update(['delivery_order_line_id' => $doLine->id]);
            $picked->push($lot);
            $need -= $take;
        }
        if ($need > 0.0001) {
            throw ValidationException::withMessages(["lines.{$soLine->id}.qty" => __(':part: only :n available.', ['part' => $product->part_no, 'n' => +($qty - $need)])]);
        }

        return $picked;
    }

    private function dropShipUnits(PurchaseOrder $po, SalesOrderLine $soLine, DeliveryOrderLine $doLine, float $qty, array $serials, User $user): Collection
    {
        $poLine = $po->lines->first(fn ($l) => $l->sales_order_line_id === $soLine->id)
            ?? $po->lines->first(fn ($l) => $l->product_id === $soLine->product_id && $l->qtyOutstanding() > 0);
        if (! $poLine) {
            throw ValidationException::withMessages(["lines.{$soLine->id}.qty" => __(':part: not on the drop-ship supplier PO.', ['part' => $soLine->part_no ?? $soLine->description])]);
        }
        if ($qty > $poLine->qtyOutstanding() + 0.0001) {
            throw ValidationException::withMessages(["lines.{$soLine->id}.qty" => __(':part: more than outstanding on the supplier PO (:n).', ['part' => $soLine->part_no, 'n' => +$poLine->qtyOutstanding()])]);
        }
        $product = $poLine->product;
        if ($product->is_serial_tracked && count($serials) !== (int) $qty) {
            throw ValidationException::withMessages(["lines.{$soLine->id}.serials" => __(':part: enter exactly :n serial numbers from the distributor.', ['part' => $product->part_no, 'n' => +$qty])]);
        }
        $base = [
            'product_id' => $product->id, 'status' => 'in_stock', 'unit_cost' => $poLine->unit_cost, 'supplier_id' => $po->supplier_id,
            'purchase_order_line_id' => $poLine->id, 'received_date' => $doLine->deliveryOrder->date, 'delivery_order_line_id' => $doLine->id,
        ];
        $rows = $product->is_serial_tracked ? array_map(fn ($s) => $base + ['serial_no' => $s, 'qty' => 1], $serials) : [$base + ['qty' => $qty]];
        $units = collect($rows)->map(fn ($r) => StockUnit::create($r));
        $poLine->increment('qty_received', $qty);
        $po->load('lines');
        $po->update(['status' => $po->lines->every(fn ($l) => $l->qtyOutstanding() <= 0) ? 'received' : 'partial']);

        return $units;
    }

    /** Assign the DO number and move picked units to delivered. */
    public function issue(DeliveryOrder $do, User $user): DeliveryOrder
    {
        return DB::transaction(function () use ($do, $user) {
            $do->load('lines.salesOrderLine', 'salesOrder.lines', 'project');
            $date = Carbon::parse($do->date);
            $isProject = (bool) $do->project_id;
            foreach ($do->lines as $line) {
                foreach (StockUnit::with('product')->where('delivery_order_line_id', $line->id)->get() as $unit) {
                    $months = $unit->product->warranty_months;
                    $from = $unit->status;
                    $unit->update([
                        'status' => 'delivered', 'customer_id' => $do->customer_id, 'project_id' => $do->project_id, 'delivered_date' => $date,
                        'warranty_start' => $isProject ? null : $date, 'warranty_end' => (! $isProject && $months) ? $date->copy()->addMonths($months) : null,
                        'reserved_sales_order_line_id' => null, 'reserved_project_id' => null,
                    ]);
                    StockMovement::create([
                        'product_id' => $unit->product_id, 'stock_unit_id' => $unit->id, 'type' => $do->is_drop_ship ? 'drop_ship' : 'deliver',
                        'qty' => $do->is_drop_ship ? 0 : -(float) $unit->qty, 'from_status' => $do->is_drop_ship ? null : $from, 'to_status' => 'delivered',
                        'reference_type' => $do->getMorphClass(), 'reference_id' => $do->id, 'user_id' => $user->id,
                    ]);
                }
                $line->salesOrderLine?->increment('qty_delivered', (float) $line->qty);
            }
            $do->update(['number' => $this->numbers->next('DO', $date), 'status' => 'issued']);
            $this->refreshOrderStatus($do->salesOrder);

            return $do;
        });
    }

    public function approveBelowCost(DeliveryOrder $do, User $approver, ?string $note = null): DeliveryOrder
    {
        if ($do->status !== 'pending_approval') {
            throw ValidationException::withMessages(['status' => __('This DO is not waiting for approval.')]);
        }
        $this->closeRequests($do, 'approved', $approver, $note);
        $do->update(['below_cost_approved' => true]);

        return $this->issue($do, $approver);
    }

    public function reject(DeliveryOrder $do, User $approver, ?string $note = null): void
    {
        DB::transaction(function () use ($do, $approver, $note) {
            $this->closeRequests($do, 'rejected', $approver, $note);
            $this->releaseUnits($do);
            $do->update(['status' => 'cancelled', 'notes' => trim($do->notes."\n".__('Rejected').': '.$note)]);
        });
    }

    public function markSigned(DeliveryOrder $do, string $date, ?string $receivedBy): void
    {
        $do->update(['status' => 'signed', 'signed_date' => $date, 'received_by_name' => $receivedBy]);
    }

    /** Superuser only. The number stays; units return to stock. */
    public function cancel(DeliveryOrder $do, User $user, string $reason): void
    {
        if ($do->invoices()->where('status', '!=', 'cancelled')->exists()) {
            throw ValidationException::withMessages(['status' => __('Cancel the invoice first.')]);
        }
        DB::transaction(function () use ($do, $user, $reason) {
            $issued = in_array($do->status, ['issued', 'signed'], true);
            foreach ($do->lines as $line) {
                if ($issued) {
                    $line->salesOrderLine?->decrement('qty_delivered', (float) $line->qty);
                }
                foreach (StockUnit::where('delivery_order_line_id', $line->id)->get() as $unit) {
                    if ($issued && ! $do->is_drop_ship) {
                        StockMovement::create(['product_id' => $unit->product_id, 'stock_unit_id' => $unit->id, 'type' => 'return', 'qty' => (float) $unit->qty,
                            'from_status' => 'delivered', 'to_status' => 'in_stock', 'reference_type' => $do->getMorphClass(), 'reference_id' => $do->id, 'user_id' => $user->id, 'note' => __('DO cancelled')]);
                    }
                }
            }
            $this->releaseUnits($do);
            $do->update(['status' => 'cancelled', 'notes' => trim($do->notes."\n".__('Cancelled').': '.$reason)]);
            if ($do->salesOrder) {
                $this->refreshOrderStatus($do->salesOrder);
            }
        });
    }

    private function releaseUnits(DeliveryOrder $do): void
    {
        foreach ($do->lines as $line) {
            foreach (StockUnit::where('delivery_order_line_id', $line->id)->get() as $unit) {
                if ($do->is_drop_ship) {
                    $unit->poLine?->decrement('qty_received', (float) $unit->qty);
                    $unit->update(['status' => 'written_off', 'delivery_order_line_id' => null, 'notes' => __('Drop-ship DO cancelled')]);

                    continue;
                }
                $unit->update(['status' => 'in_stock', 'delivery_order_line_id' => null, 'customer_id' => null, 'project_id' => null,
                    'delivered_date' => null, 'warranty_start' => null, 'warranty_end' => null]);
            }
        }
    }

    public function refreshOrderStatus(SalesOrder $order): void
    {
        $order->load('lines');
        if (in_array($order->status, ['cancelled', 'closed', 'invoiced'], true)) {
            return;
        }
        $products = $order->lines->where('item_group', 'product');
        $delivered = $products->sum('qty_delivered');
        $status = $delivered <= 0 ? 'open' : ($products->every(fn ($l) => $l->qtyOutstanding() <= 0) ? 'delivered' : 'partial_delivered');
        $order->update(['status' => $status]);
    }

    private function closeRequests($m, string $status, User $by, ?string $note): void
    {
        ApprovalRequest::where('approvable_type', $m->getMorphClass())->where('approvable_id', $m->id)->where('status', 'pending')->get()
            ->each(fn ($r) => $r->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]));
    }
}
