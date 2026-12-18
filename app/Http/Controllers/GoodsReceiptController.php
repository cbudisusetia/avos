<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\Warehouse;
use App\Services\PurchasingService;
use Illuminate\Http\Request;

/** Warehouse receiving: pick the supplier PO, record qty and serials. No prices shown. */
class GoodsReceiptController extends Controller
{
    public function index()
    {
        $orders = PurchaseOrder::with(['supplier', 'lines' => fn ($q) => $q->whereColumn('qty_received', '<', 'qty')->orderBy('eta')])
            ->whereIn('status', ['approved', 'sent', 'partial'])->where('is_drop_ship', false)
            ->orderBy('date')->get();

        return view('receiving.index', compact('orders'));
    }

    public function create(PurchaseOrder $purchaseOrder)
    {
        abort_unless(in_array($purchaseOrder->status, ['approved', 'sent', 'partial'], true) && ! $purchaseOrder->is_drop_ship, 404);

        return view('receiving.create', [
            'po' => $purchaseOrder->load(['supplier', 'lines.product.brand']),
            'warehouses' => Warehouse::where('is_active', true)->get(),
        ]);
    }

    public function store(Request $request, PurchaseOrder $purchaseOrder, PurchasingService $service)
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'supplier_do_no' => ['nullable', 'string', 'max:100'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array'],
            'lines.*.qty' => ['nullable', 'numeric', 'min:0'],
            'lines.*.serials' => ['nullable', 'string', 'max:20000'],
        ]);

        $lines = collect($data['lines'])->map(fn ($l) => [
            'qty' => $l['qty'] ?? 0,
            'serials' => preg_split('/[\r\n,;\t]+/', (string) ($l['serials'] ?? '')),
        ])->all();

        $receipt = $service->receive($purchaseOrder, collect($data)->except('lines')->all(), $lines, $request->user());

        return redirect()->route($request->user()->canDo('purchasing.manage') ? 'purchase-orders.show' : 'receiving.index', $purchaseOrder)
            ->with('status', __('Goods received: :n line(s).', ['n' => $receipt->lines()->count()]));
    }
}
