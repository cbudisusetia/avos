<?php

namespace App\Services;

use App\Models\CustomerReturn;
use App\Models\CustomerReturnUnit;
use App\Models\DeliveryOrder;
use App\Models\Invoice;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer returns (RET-AVT) against a delivered DO.
 *  restock: goods back into sellable stock (wrong item, cancelled delivery)
 *  rma:     faulty unit taken in for repair/claim at the principal; resolved later per unit
 *  replace: faulty unit swapped now with a unit from stock (same warranty end); faulty unit waits for claim
 *  credit:  goods back into stock and a nota retur credit (DPP + PPN) on the invoice
 */
class ReturnService
{
    public function __construct(private DocumentNumber $numbers, private BillingService $billing) {}

    /**
     * @param  array  $items  [stock_unit_id => qty]
     * @param  array  $conditions  [stock_unit_id => text]
     * @param  array  $replacements  [stock_unit_id => replacement stock_unit_id] (replace only)
     */
    public function create(DeliveryOrder $do, array $data, array $items, array $conditions, array $replacements, User $user): CustomerReturn
    {
        return DB::transaction(function () use ($do, $data, $items, $conditions, $replacements, $user) {
            $lineIds = $do->lines()->pluck('id');
            $date = Carbon::parse($data['date']);
            $ret = CustomerReturn::create([
                'number' => $this->numbers->next('RET', $date), 'customer_id' => $do->customer_id, 'delivery_order_id' => $do->id,
                'invoice_id' => $data['invoice_id'] ?? null, 'date' => $date, 'resolution' => $data['resolution'], 'reason' => $data['reason'] ?? null,
                'notes' => $data['notes'] ?? null, 'status' => $data['resolution'] === 'rma' || $data['resolution'] === 'replace' ? 'open' : 'closed', 'created_by' => $user->id,
            ]);
            foreach ($items as $unitId => $qty) {
                $qty = (float) $qty;
                if ($qty <= 0) {
                    continue;
                }
                $unit = StockUnit::whereIn('delivery_order_line_id', $lineIds)->where('status', 'delivered')->lockForUpdate()->find($unitId);
                if (! $unit || $qty > (float) $unit->qty) {
                    throw ValidationException::withMessages(['items' => __('A unit is no longer at the customer or the quantity is too high.')]);
                }
                $unit = $this->split($unit, $qty);
                $row = $ret->units()->create(['stock_unit_id' => $unit->id, 'product_id' => $unit->product_id, 'qty' => $qty, 'condition' => $conditions[$unitId] ?? null]);
                match ($data['resolution']) {
                    'restock', 'credit' => $this->toStock($unit, $ret, $user),
                    'rma' => $this->move($unit, 'in_service', [], 'service_in', $qty, $ret, $user, __('RMA: taken in from customer')),
                    'replace' => $this->replace($row, $unit, (int) ($replacements[$unitId] ?? 0), $ret, $user),
                };
            }
            if (! $ret->units()->exists()) {
                throw ValidationException::withMessages(['items' => __('Tick at least one unit to return.')]);
            }
            if ($data['resolution'] === 'credit') {
                $this->credit($ret, (float) $data['credit_amount'], (float) $data['credit_ppn']);
            }

            return $ret;
        });
    }

    /** Close an RMA unit: back_to_customer, swapped (new serial from the principal), restock or write_off. */
    public function resolve(CustomerReturnUnit $row, string $result, ?string $newSerial, string $date, User $user): void
    {
        DB::transaction(function () use ($row, $result, $newSerial, $date, $user) {
            $ret = $row->customerReturn;
            $unit = $row->stockUnit()->lockForUpdate()->firstOrFail();
            if ($row->result || $unit->status !== 'in_service') {
                throw ValidationException::withMessages(['result' => __('This unit is already resolved.')]);
            }
            $atCustomer = $ret->resolution === 'rma'; // replace: the customer already has a replacement
            switch ($result) {
                case 'back_to_customer':
                    abort_unless($atCustomer, 422);
                    $this->move($unit, 'delivered', [], 'service_out', -(float) $unit->qty, $ret, $user, __('RMA: back to customer after repair'));
                    break;
                case 'swapped':
                    $new = $unit->replicate(['serial_no']);
                    $new->fill(['serial_no' => $newSerial, 'status' => $atCustomer ? 'delivered' : 'in_stock', 'notes' => __('Replacement for SN :sn (:no)', ['sn' => $unit->serial_no, 'no' => $ret->number])]);
                    if (! $atCustomer) {
                        $new->fill(['customer_id' => null, 'project_id' => null, 'delivery_order_line_id' => null, 'delivered_date' => null, 'warranty_start' => null, 'warranty_end' => null]);
                    }
                    $new->save();
                    StockMovement::create(['product_id' => $new->product_id, 'stock_unit_id' => $new->id, 'type' => 'service_in', 'qty' => $atCustomer ? 0 : (float) $new->qty,
                        'to_status' => $new->status, 'reference_type' => $ret->getMorphClass(), 'reference_id' => $ret->id, 'user_id' => $user->id, 'note' => __('RMA: replacement unit from principal')]);
                    $this->move($unit, 'written_off', ['notes' => trim(($unit->notes ?? '').' '.__('Swapped by principal (:no)', ['no' => $ret->number]))], 'service_out', -(float) $unit->qty, $ret, $user, __('RMA: swapped by principal'));
                    $row->replacement_unit_id = $new->id;
                    break;
                case 'restock':
                    $this->toStock($unit, $ret, $user, 'service_out');
                    break;
                case 'write_off':
                    $this->move($unit, 'written_off', [], 'adjust', -(float) $unit->qty, $ret, $user, __('RMA: written off'));
                    break;
                default:
                    abort(422);
            }
            $row->fill(['result' => $result, 'resolved_date' => $date])->save();
            if ($ret->units()->whereNull('result')->doesntExist()) {
                $ret->update(['status' => 'closed']);
            }
        });
    }

    private function replace(CustomerReturnUnit $row, StockUnit $faulty, int $replacementId, CustomerReturn $ret, User $user): void
    {
        $src = StockUnit::available()->where('product_id', $faulty->product_id)->whereNull('reserved_project_id')->whereNull('reserved_sales_order_line_id')->lockForUpdate()->find($replacementId);
        if (! $src || (float) $src->qty < (float) $faulty->qty) {
            throw ValidationException::withMessages(['replacements' => __('Pick a free unit of the same product as replacement.')]);
        }
        $new = $this->split($src, (float) $faulty->qty);
        $this->move($new, 'delivered', ['customer_id' => $faulty->customer_id, 'project_id' => $faulty->project_id, 'delivery_order_line_id' => $faulty->delivery_order_line_id,
            'delivered_date' => $ret->date, 'warranty_start' => $faulty->warranty_start, 'warranty_end' => $faulty->warranty_end], 'deliver', -(float) $new->qty, $ret, $user, __('Replacement for SN :sn', ['sn' => $faulty->serial_no ?? '-']));
        $this->move($faulty, 'in_service', ['customer_id' => null, 'project_id' => null, 'delivery_order_line_id' => null, 'delivered_date' => null, 'warranty_start' => null, 'warranty_end' => null],
            'service_in', (float) $faulty->qty, $ret, $user, __('Faulty unit taken back, to claim at the principal'));
        $row->update(['replacement_unit_id' => $new->id]);
    }

    private function credit(CustomerReturn $ret, float $amount, float $ppn): void
    {
        if ($amount <= 0) {
            return;
        }
        $inv = Invoice::where('customer_id', $ret->customer_id)->where('type', 'invoice')->whereNotIn('status', ['cancelled', 'converted', 'draft'])->lockForUpdate()->find($ret->invoice_id);
        if (! $inv) {
            throw ValidationException::withMessages(['invoice_id' => __('Pick the invoice to credit.')]);
        }
        $ret->update(['credit_amount' => $amount, 'credit_ppn' => $ppn]);
        $inv->update(['credit_amount' => (float) $inv->credit_amount + $amount + $ppn]);
        $this->billing->refreshStatus($inv);
    }

    private function toStock(StockUnit $unit, CustomerReturn $ret, User $user, string $type = 'return'): void
    {
        $this->move($unit, 'in_stock', ['customer_id' => null, 'project_id' => null, 'delivery_order_line_id' => null, 'delivered_date' => null, 'warranty_start' => null, 'warranty_end' => null],
            $type, (float) $unit->qty, $ret, $user, __('Returned by customer'));
    }

    /** Take $qty out of a lot as its own row (serial units have qty 1 and are returned whole). */
    private function split(StockUnit $unit, float $qty): StockUnit
    {
        if ($qty >= (float) $unit->qty) {
            return $unit;
        }
        $part = $unit->replicate();
        $part->qty = $qty;
        $part->save();
        $unit->update(['qty' => (float) $unit->qty - $qty]);

        return $part;
    }

    private function move(StockUnit $unit, string $to, array $extra, string $type, float $qty, CustomerReturn $ret, User $user, string $note): void
    {
        $from = $unit->status;
        $unit->update(['status' => $to] + $extra);
        StockMovement::create(['product_id' => $unit->product_id, 'stock_unit_id' => $unit->id, 'type' => $type, 'qty' => $qty, 'from_status' => $from, 'to_status' => $to,
            'reference_type' => $ret->getMorphClass(), 'reference_id' => $ret->id, 'user_id' => $user->id, 'note' => mb_substr($ret->number.' · '.$note, 0, 250)]);
    }
}
