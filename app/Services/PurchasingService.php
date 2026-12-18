<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\EtaChange;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Supplier PO life cycle: draft -> (pending_approval) -> approved -> sent -> partial -> received -> closed.
 * Approval by a superuser is needed above the threshold (default Rp1,000,000); a superuser's own POs are approved at once.
 */
class PurchasingService
{
    public function __construct(private DocumentNumber $numbers) {}

    /**
     * Save header + lines of a draft PO. Lines: product_id|part_no, description, qty, uom, unit_cost, availability, eta,
     * brand (for new products). An unknown part no. creates a product flagged "needs review".
     */
    public function save(PurchaseOrder $po, array $header, array $lines, User $user): PurchaseOrder
    {
        if ($po->exists && ! in_array($po->status, ['draft', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => __('Only draft POs can be edited.')]);
        }

        return DB::transaction(function () use ($po, $header, $lines, $user) {
            $po->fill($header);
            if (! $po->exists) {
                $po->created_by = $user->id;
                $po->status = 'draft';
            }
            if ($po->status === 'rejected') {
                $po->status = 'draft';
            }
            $po->save();

            $po->lines()->delete();
            $subtotal = 0;
            foreach (array_values($lines) as $i => $line) {
                $product = $this->resolveProduct($line, $user);
                $total = round((float) $line['qty'] * (float) $line['unit_cost'], 2);
                $subtotal += $total;
                $po->lines()->create([
                    'sort' => $i,
                    'product_id' => $product->id,
                    'sales_order_line_id' => $line['sales_order_line_id'] ?? null,
                    'project_id' => $line['project_id'] ?? $po->project_id,
                    'description' => ($line['description'] ?? null) ?: $product->name,
                    'qty' => $line['qty'],
                    'uom' => ($line['uom'] ?? null) ?: $product->uom,
                    'unit_cost' => $line['unit_cost'],
                    'line_total' => $total,
                    'availability' => $line['availability'] ?? 'ready',
                    'eta' => ($line['eta'] ?? null) ?: null,
                ]);
            }
            $ppn = round($subtotal * (float) Setting::get('ppn_rate', 11) / 100, 2);
            $po->update(['subtotal' => $subtotal, 'ppn' => $ppn, 'total' => $subtotal + $ppn]);

            return $po->fresh('lines');
        });
    }

    private function resolveProduct(array $line, User $user): Product
    {
        if (! empty($line['product_id'])) {
            return Product::findOrFail($line['product_id']);
        }
        $partNo = trim((string) ($line['part_no'] ?? ''));
        if ($partNo === '') {
            throw ValidationException::withMessages(['lines' => __('Every line needs a part number.')]);
        }
        if ($product = Product::findByPartNo($partNo)) {
            return $product;
        }

        $brand = ! empty($line['brand']) ? Brand::firstOrCreate(['name' => trim($line['brand'])]) : null;
        $hardware = ProductCategory::where('code', 'hardware')->first();

        $product = Product::create([
            'part_no' => $partNo,
            'name' => ($line['description'] ?? null) ?: $partNo,
            'brand_id' => $brand?->id,
            'category_id' => $hardware?->id,
            'item_group' => 'product',
            'is_serial_tracked' => (bool) $hardware?->serial_tracked_default,
            'uom' => ($line['uom'] ?? null) ?: 'Unit',
            'needs_review' => true,
        ]);
        AuditLog::record('product_auto_created', $product, null, ['part_no' => $partNo], 'From supplier PO');

        return $product;
    }

    /** Submit a draft: approve at once (superuser or under threshold) or ask a superuser. */
    public function submit(PurchaseOrder $po, User $user): PurchaseOrder
    {
        if ($po->status !== 'draft') {
            throw ValidationException::withMessages(['status' => __('Only draft POs can be submitted.')]);
        }
        if ($po->lines()->count() === 0) {
            throw ValidationException::withMessages(['lines' => __('Add at least one line.')]);
        }
        $missingEta = $po->lines()->where('availability', 'indent')->whereNull('eta')->exists();
        if ($missingEta) {
            throw ValidationException::withMessages(['lines' => __('Indent lines need an ETA.')]);
        }

        $threshold = (float) Setting::get('supplier_po_approval_threshold', 1000000);
        if ($user->isSuperuser() || (float) $po->subtotal <= $threshold) {
            return $this->approve($po, $user, $user->isSuperuser() ? 'Superuser PO, auto-approved' : 'Under approval threshold');
        }

        $po->update(['status' => 'pending_approval']);
        ApprovalRequest::create([
            'approvable_type' => $po->getMorphClass(), 'approvable_id' => $po->id,
            'type' => 'supplier_po', 'requested_by' => $user->id,
            'reason' => __('Supplier PO above :amount', ['amount' => number_format($threshold, 0, ',', '.')]),
        ]);

        return $po;
    }

    public function approve(PurchaseOrder $po, User $approver, ?string $note = null): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $approver, $note) {
            $po->refresh();
            if (! in_array($po->status, ['draft', 'pending_approval'], true)) {
                throw ValidationException::withMessages(['status' => __('This PO is not waiting for approval.')]);
            }
            $po->update([
                'status' => 'approved',
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'number' => $po->number ?? $this->numbers->next('PO', Carbon::parse($po->date)),
            ]);
            $this->closeRequests($po, 'approved', $approver, $note);

            return $po;
        });
    }

    public function reject(PurchaseOrder $po, User $approver, string $note): PurchaseOrder
    {
        if ($po->status !== 'pending_approval') {
            throw ValidationException::withMessages(['status' => __('This PO is not waiting for approval.')]);
        }
        $po->update(['status' => 'rejected']);
        $this->closeRequests($po, 'rejected', $approver, $note);

        return $po;
    }

    private function closeRequests(PurchaseOrder $po, string $status, User $by, ?string $note): void
    {
        ApprovalRequest::where('approvable_type', $po->getMorphClass())->where('approvable_id', $po->id)
            ->where('status', 'pending')->get()
            ->each(fn ($r) => $r->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]));
    }

    public function updateEta(PurchaseOrderLine $line, ?string $eta, ?string $reason, User $user): void
    {
        $old = $line->eta?->toDateString();
        if ($old === $eta) {
            return;
        }
        DB::transaction(function () use ($line, $eta, $reason, $user, $old) {
            EtaChange::create(['purchase_order_line_id' => $line->id, 'old_eta' => $old, 'new_eta' => $eta, 'reason' => $reason, 'user_id' => $user->id]);
            $line->update(['eta' => $eta]);
        });
    }

    /**
     * Record goods received. $lines: [po_line_id => ['qty' => n, 'serials' => [..]]].
     * Serial-tracked items need exactly one serial per unit; serials must not already be in stock.
     */
    public function receive(PurchaseOrder $po, array $header, array $lines, User $user): GoodsReceipt
    {
        if (! in_array($po->status, ['approved', 'sent', 'partial'], true)) {
            throw ValidationException::withMessages(['status' => __('Goods can only be received on an approved PO.')]);
        }
        if ($po->is_drop_ship) {
            throw ValidationException::withMessages(['status' => __('Drop-ship goods go straight to the customer and are recorded with the DO.')]);
        }

        return DB::transaction(function () use ($po, $header, $lines, $user) {
            $receipt = $po->receipts()->create($header + ['received_by' => $user->id, 'warehouse_id' => $header['warehouse_id'] ?? $po->warehouse_id]);
            $any = false;

            foreach ($lines as $lineId => $data) {
                $qty = (float) ($data['qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                /** @var PurchaseOrderLine $line */
                $line = $po->lines()->lockForUpdate()->findOrFail($lineId);
                $product = $line->product;
                if ($qty > $line->qtyOutstanding() + 0.0001) {
                    throw ValidationException::withMessages(["lines.$lineId.qty" => __(':part: received more than ordered (:n outstanding).', ['part' => $product->part_no, 'n' => +$line->qtyOutstanding()])]);
                }

                $serials = array_values(array_filter(array_map('trim', $data['serials'] ?? [])));
                if ($product->is_serial_tracked) {
                    if (floor($qty) != $qty || count($serials) !== (int) $qty) {
                        throw ValidationException::withMessages(["lines.$lineId.serials" => __(':part: enter exactly :n serial numbers.', ['part' => $product->part_no, 'n' => +$qty])]);
                    }
                    if (count(array_unique($serials)) !== count($serials)) {
                        throw ValidationException::withMessages(["lines.$lineId.serials" => __(':part: duplicate serial numbers.', ['part' => $product->part_no])]);
                    }
                    $existing = StockUnit::where('product_id', $product->id)->whereIn('serial_no', $serials)->whereNotIn('status', ['delivered', 'written_off'])->pluck('serial_no');
                    if ($existing->isNotEmpty()) {
                        throw ValidationException::withMessages(["lines.$lineId.serials" => __('Already in stock: :serials', ['serials' => $existing->join(', ')])]);
                    }
                }

                $receiptLine = $receipt->lines()->create(['purchase_order_line_id' => $line->id, 'product_id' => $product->id, 'qty' => $qty]);
                $reserved = $line->sales_order_line_id || $line->project_id;
                $base = [
                    'product_id' => $product->id,
                    'warehouse_id' => $receipt->warehouse_id,
                    'status' => $reserved ? 'reserved' : 'in_stock',
                    'unit_cost' => $line->unit_cost,
                    'supplier_id' => $po->supplier_id,
                    'purchase_order_line_id' => $line->id,
                    'goods_receipt_line_id' => $receiptLine->id,
                    'received_date' => $receipt->date,
                    'reserved_sales_order_line_id' => $line->sales_order_line_id,
                    'reserved_project_id' => $line->project_id,
                ];

                $units = $product->is_serial_tracked
                    ? array_map(fn ($s) => $base + ['serial_no' => $s, 'qty' => 1], $serials)
                    : [$base + ['serial_no' => null, 'qty' => $qty]];

                foreach ($units as $unitData) {
                    $unit = StockUnit::create($unitData);
                    StockMovement::create([
                        'product_id' => $product->id, 'stock_unit_id' => $unit->id, 'type' => 'receive', 'qty' => $unit->qty,
                        'to_status' => $unit->status, 'reference_type' => $receipt->getMorphClass(), 'reference_id' => $receipt->id,
                        'user_id' => $user->id, 'note' => $po->number,
                    ]);
                }

                $line->increment('qty_received', $qty);
                $any = true;
            }

            if (! $any) {
                throw ValidationException::withMessages(['lines' => __('Enter the quantity received on at least one line.')]);
            }

            $po->load('lines');
            $done = $po->lines->every(fn ($l) => $l->qtyOutstanding() <= 0);
            $po->update(['status' => $done ? 'received' : 'partial']);

            return $receipt;
        });
    }

    public function cancel(PurchaseOrder $po, User $user, string $reason): void
    {
        if ($po->lines()->where('qty_received', '>', 0)->exists()) {
            throw ValidationException::withMessages(['status' => __('Goods were already received on this PO; it cannot be cancelled.')]);
        }
        $po->update(['status' => 'cancelled']);
        $this->closeRequests($po, 'rejected', $user, $reason);
        AuditLog::record('cancelled', $po, null, null, $reason);
    }
}
