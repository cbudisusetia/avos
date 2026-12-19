<?php

namespace App\Services;

use App\Models\DemoLoan;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Demo units: units set aside from sellable stock (is_demo, status demo) and lent out on a GEN-AVT loan form.
 * Ordinary free units (one piece) can be lent too; they come back to sellable stock.
 */
class DemoService
{
    public function __construct(private DocumentNumber $numbers) {}

    /** Units that can go out on a loan now. */
    public static function lendable()
    {
        return StockUnit::with('product')->where('qty', 1)->whereNull('reserved_project_id')->whereNull('reserved_sales_order_line_id')
            ->where(fn ($q) => $q->where('status', 'demo')->orWhere(fn ($q) => $q->where('status', 'in_stock')->where('is_demo', false)))
            ->orderByDesc('is_demo')->orderBy('product_id');
    }

    public function markDemo(StockUnit $unit, User $user): void
    {
        if ($unit->status !== 'in_stock' || (float) $unit->qty !== 1.0 || $unit->reserved_project_id || $unit->reserved_sales_order_line_id) {
            throw ValidationException::withMessages(['unit' => __('Only a free single unit in stock can become a demo unit.')]);
        }
        $this->move($unit, 'demo', ['is_demo' => true], 'adjust', 0, __('Set aside as demo unit'), $user);
    }

    /** Back to sellable stock, flagged ex-demo so sales know it was used. */
    public function release(StockUnit $unit, User $user): void
    {
        if ($unit->status !== 'demo') {
            throw ValidationException::withMessages(['unit' => __('Only a demo unit in the warehouse can be released.')]);
        }
        $this->move($unit, 'in_stock', ['is_demo' => false, 'is_ex_demo' => true], 'adjust', 0, __('Released from demo pool (ex-demo)'), $user);
    }

    public function lend(array $data, array $unitIds, array $accessories, User $user): DemoLoan
    {
        return DB::transaction(function () use ($data, $unitIds, $accessories, $user) {
            $units = self::lendable()->whereIn('id', $unitIds)->lockForUpdate()->get();
            if ($units->count() !== count(array_unique($unitIds)) || $units->isEmpty()) {
                throw ValidationException::withMessages(['units' => __('Some units are no longer available. Reload and pick again.')]);
            }
            $loan = DemoLoan::create($data + ['number' => $this->numbers->next('GEN', \Illuminate\Support\Carbon::parse($data['loan_date'])), 'status' => 'out', 'created_by' => $user->id]);
            foreach ($units as $unit) {
                $loan->units()->attach($unit->id, ['accessories' => $accessories[$unit->id] ?? null]);
                $this->move($unit, 'loaned', [], 'loan_out', -1, $loan->number.' · '.$loan->borrower_name, $user, $loan);
            }

            return $loan;
        });
    }

    /** $returns = [unit_id => condition]; returned units go back to the demo pool or to stock. */
    public function giveBack(DemoLoan $loan, array $returns, string $date, User $user): void
    {
        DB::transaction(function () use ($loan, $returns, $date, $user) {
            foreach ($loan->units()->wherePivotNull('returned_date')->get() as $unit) {
                if (! array_key_exists($unit->id, $returns)) {
                    continue;
                }
                $loan->units()->updateExistingPivot($unit->id, ['returned_date' => $date, 'return_condition' => $returns[$unit->id] ?: null]);
                $this->move($unit, $unit->is_demo ? 'demo' : 'in_stock', [], 'loan_return', 1, $loan->number.($returns[$unit->id] ? ' · '.$returns[$unit->id] : ''), $user, $loan);
            }
            $open = $loan->units()->wherePivotNull('returned_date')->count();
            $loan->update(['status' => $open ? 'partially_returned' : 'returned', 'returned_date' => $open ? null : $date]);
        });
    }

    private function move(StockUnit $unit, string $to, array $extra, string $type, float $qty, string $note, User $user, ?DemoLoan $loan = null): void
    {
        $from = $unit->status;
        $unit->update(['status' => $to] + $extra);
        StockMovement::create(['product_id' => $unit->product_id, 'stock_unit_id' => $unit->id, 'type' => $type, 'qty' => $qty,
            'from_status' => $from, 'to_status' => $to, 'reference_type' => $loan?->getMorphClass(), 'reference_id' => $loan?->id,
            'user_id' => $user->id, 'note' => mb_substr($note, 0, 250)]);
    }
}
