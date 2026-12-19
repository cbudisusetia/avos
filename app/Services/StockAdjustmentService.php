<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock correction after a count (opname): warehouse proposes, a superuser approves, then stock changes.
 * Serial products: one line per missing or found serial. Other products: system qty vs counted qty.
 * A superuser's own correction is applied at once.
 */
class StockAdjustmentService
{
    /** Units that count as physically in the warehouse. */
    public const IN_WAREHOUSE = ['in_stock', 'reserved', 'demo'];

    /**
     * @param  array  $rows  each: part_no, counted (non-serial), missing (serials text), found (serials text)
     */
    public function propose(array $data, array $rows, User $user): StockAdjustment
    {
        return DB::transaction(function () use ($data, $rows, $user) {
            $adj = StockAdjustment::create(['date' => $data['date'], 'reason' => $data['reason'], 'notes' => $data['notes'] ?? null, 'status' => 'pending', 'created_by' => $user->id]);
            foreach ($rows as $i => $r) {
                if (blank($r['part_no'] ?? null)) {
                    continue;
                }
                $p = Product::where('part_no', trim($r['part_no']))->first()
                    ?? throw ValidationException::withMessages(["rows.$i.part_no" => __('Unknown part no. :p', ['p' => $r['part_no']])]);
                $cost = (float) ($p->costStats()['avg'] ?? StockUnit::where('product_id', $p->id)->latest('id')->value('unit_cost') ?? 0);
                if ($p->is_serial_tracked) {
                    foreach ($this->serials($r['missing'] ?? '') as $sn) {
                        $u = StockUnit::where('product_id', $p->id)->where('serial_no', $sn)->whereIn('status', self::IN_WAREHOUSE)->first()
                            ?? throw ValidationException::withMessages(["rows.$i.missing" => __('SN :sn of :p is not in the warehouse.', ['sn' => $sn, 'p' => $p->part_no])]);
                        $adj->lines()->create(['product_id' => $p->id, 'stock_unit_id' => $u->id, 'serial_no' => $sn, 'system_qty' => 1, 'counted_qty' => 0, 'unit_cost' => $u->unit_cost]);
                    }
                    foreach ($this->serials($r['found'] ?? '') as $sn) {
                        if (StockUnit::where('product_id', $p->id)->where('serial_no', $sn)->whereIn('status', self::IN_WAREHOUSE)->exists()) {
                            throw ValidationException::withMessages(["rows.$i.found" => __('SN :sn of :p is already in stock.', ['sn' => $sn, 'p' => $p->part_no])]);
                        }
                        $adj->lines()->create(['product_id' => $p->id, 'serial_no' => $sn, 'system_qty' => 0, 'counted_qty' => 1, 'unit_cost' => $cost]);
                    }
                } else {
                    if (! isset($r['counted']) || $r['counted'] === '') {
                        throw ValidationException::withMessages(["rows.$i.counted" => __('Enter the counted qty for :p.', ['p' => $p->part_no])]);
                    }
                    $system = (float) StockUnit::where('product_id', $p->id)->whereIn('status', self::IN_WAREHOUSE)->sum('qty');
                    if (abs($system - (float) $r['counted']) > 0.0001) {
                        $adj->lines()->create(['product_id' => $p->id, 'system_qty' => $system, 'counted_qty' => (float) $r['counted'], 'unit_cost' => $cost]);
                    }
                }
            }
            if (! $adj->lines()->exists()) {
                throw ValidationException::withMessages(['rows' => __('No difference to correct.')]);
            }
            if ($user->isSuperuser()) {
                $this->apply($adj, $user);
            } else {
                ApprovalRequest::create(['type' => 'stock_adjustment', 'approvable_type' => $adj->getMorphClass(), 'approvable_id' => $adj->id,
                    'requested_by' => $user->id, 'status' => 'pending', 'reason' => $adj->reason]);
            }

            return $adj;
        });
    }

    public function decide(StockAdjustment $adj, bool $approve, ?string $note, User $user): void
    {
        DB::transaction(function () use ($adj, $approve, $note, $user) {
            abort_unless($adj->status === 'pending', 422);
            ApprovalRequest::where('approvable_type', $adj->getMorphClass())->where('approvable_id', $adj->id)->where('status', 'pending')
                ->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
            $approve ? $this->apply($adj, $user) : $adj->update(['status' => 'rejected', 'approved_by' => $user->id, 'approved_at' => now()]);
        });
    }

    private function apply(StockAdjustment $adj, User $user): void
    {
        foreach ($adj->lines()->with('product')->get() as $line) {
            $diff = (float) $line->counted_qty - (float) $line->system_qty;
            if ($line->stock_unit_id) { // missing serial
                $u = StockUnit::lockForUpdate()->find($line->stock_unit_id);
                if (! $u || ! in_array($u->status, self::IN_WAREHOUSE, true)) {
                    continue; // already moved meanwhile
                }
                $this->move($u, 'written_off', -(float) $u->qty, $adj, $user, ['reserved_project_id' => null, 'reserved_sales_order_line_id' => null]);
            } elseif ($diff > 0) {
                $u = StockUnit::create(['product_id' => $line->product_id, 'serial_no' => $line->serial_no, 'qty' => $diff, 'status' => 'in_stock',
                    'unit_cost' => $line->unit_cost, 'received_date' => $adj->date, 'notes' => __('Found at stock count (:r)', ['r' => $adj->reason])]);
                StockMovement::create(['product_id' => $u->product_id, 'stock_unit_id' => $u->id, 'type' => 'adjust', 'qty' => $diff, 'to_status' => 'in_stock',
                    'reference_type' => $adj->getMorphClass(), 'reference_id' => $adj->id, 'user_id' => $user->id, 'note' => mb_substr($adj->reason, 0, 250)]);
            } elseif ($diff < 0) {
                $need = -$diff; // take from free lots first (oldest), then reserved / demo
                $lots = StockUnit::where('product_id', $line->product_id)->whereIn('status', self::IN_WAREHOUSE)->lockForUpdate()
                    ->orderByRaw("CASE status WHEN 'in_stock' THEN 0 WHEN 'demo' THEN 1 ELSE 2 END")->orderBy('received_date')->orderBy('id')->get();
                foreach ($lots as $u) {
                    if ($need <= 0) {
                        break;
                    }
                    $take = min($need, (float) $u->qty);
                    if ($take < (float) $u->qty) {
                        $part = $u->replicate();
                        $part->qty = $take;
                        $part->save();
                        $u->update(['qty' => (float) $u->qty - $take]);
                        $u = $part;
                    }
                    $this->move($u, 'written_off', -$take, $adj, $user);
                    $need -= $take;
                }
            }
        }
        $adj->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()]);
    }

    private function move(StockUnit $u, string $to, float $qty, StockAdjustment $adj, User $user, array $extra = []): void
    {
        $from = $u->status;
        $u->update(['status' => $to, 'notes' => trim(($u->notes ?? '').' '.__('Stock count: :r', ['r' => $adj->reason]))] + $extra);
        StockMovement::create(['product_id' => $u->product_id, 'stock_unit_id' => $u->id, 'type' => 'adjust', 'qty' => $qty, 'from_status' => $from, 'to_status' => $to,
            'reference_type' => $adj->getMorphClass(), 'reference_id' => $adj->id, 'user_id' => $user->id, 'note' => mb_substr($adj->reason, 0, 250)]);
    }

    private function serials(string $text): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $text)))));
    }
}
