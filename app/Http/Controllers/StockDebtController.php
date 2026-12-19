<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockDebt;
use App\Models\StockMovement;
use App\Models\StockUnit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockDebtController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'part_no' => ['required', 'string', 'max:100'],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $product = Product::findByPartNo($data['part_no'])
            ?? throw ValidationException::withMessages(['part_no' => __('Part number not found in the product list.')]);
        StockDebt::create(['product_id' => $product->id, 'qty' => $data['qty'], 'note' => $data['note'], 'created_by' => $request->user()->id]);

        return back()->with('status', __('Added to the replacement list.'));
    }

    public function update(Request $request, StockDebt $debt)
    {
        $debt->update($request->validate(['note' => ['nullable', 'string', 'max:1000']]));

        return back()->with('status', __('Saved.'));
    }

    /** Mark as replaced; optionally take the replacement units out of stock (given back to the lender). */
    public function settle(Request $request, StockDebt $debt)
    {
        $data = $request->validate(['from_stock' => ['nullable', 'boolean'], 'settled_note' => ['nullable', 'string', 'max:1000']]);
        abort_if($debt->status !== 'open', 422);

        DB::transaction(function () use ($debt, $data, $request) {
            if (! empty($data['from_stock'])) {
                $need = (float) $debt->qty;
                $units = StockUnit::where('product_id', $debt->product_id)->where('status', 'in_stock')->where('is_demo', false)
                    ->orderBy('received_date')->orderBy('id')->lockForUpdate()->get();
                if ($units->sum('qty') < $need) {
                    throw ValidationException::withMessages(['from_stock' => __('Not enough free stock to give back :n.', ['n' => +$need])]);
                }
                foreach ($units as $u) {
                    if ($need <= 0) {
                        break;
                    }
                    $take = min($need, (float) $u->qty);
                    if ($take < (float) $u->qty) {
                        $u->update(['qty' => (float) $u->qty - $take]);
                        $u = $u->replicate()->fill(['qty' => $take]);
                        $u->save();
                    }
                    $u->update(['status' => 'written_off', 'notes' => trim(($u->notes ?? '').' Replacement for borrowed/spare item.')]);
                    StockMovement::create(['product_id' => $u->product_id, 'stock_unit_id' => $u->id, 'type' => 'adjust', 'qty' => -$take,
                        'from_status' => 'in_stock', 'to_status' => 'written_off', 'reference_type' => $debt->getMorphClass(), 'reference_id' => $debt->id,
                        'user_id' => $request->user()->id, 'note' => 'Replacement given back']);
                    $need -= $take;
                }
            }
            $debt->update(['status' => 'settled', 'settled_note' => $data['settled_note'] ?? null, 'settled_by' => $request->user()->id, 'settled_at' => now()]);
        });

        return back()->with('status', __('Marked as replaced.'));
    }
}
