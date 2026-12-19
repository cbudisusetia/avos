<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\PurchaseOrderLine;
use App\Models\StockUnit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Full stock list, incoming list and serial search: superuser, operations and warehouse only. */
class StockController extends Controller
{
    public function index(Request $request)
    {
        $statusSums = StockUnit::query()
            ->select('product_id')
            ->selectRaw("SUM(CASE WHEN status = 'in_stock' AND is_demo = 0 THEN qty ELSE 0 END) as free_qty")
            ->selectRaw("SUM(CASE WHEN status = 'reserved' THEN qty ELSE 0 END) as reserved_qty")
            ->selectRaw("SUM(CASE WHEN is_demo = 1 AND status IN ('in_stock','demo','loaned') THEN qty ELSE 0 END) as demo_qty")
            ->selectRaw("SUM(CASE WHEN status = 'in_service' THEN qty ELSE 0 END) as service_qty")
            ->groupBy('product_id');

        $incoming = PurchaseOrderLine::query()
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_lines.purchase_order_id')
            ->whereIn('purchase_orders.status', ['approved', 'sent', 'partial'])
            ->where('purchase_orders.is_drop_ship', false)
            ->select('purchase_order_lines.product_id')
            ->selectRaw('SUM(purchase_order_lines.qty - purchase_order_lines.qty_received) as incoming_qty')
            ->selectRaw('MIN(purchase_order_lines.eta) as next_eta')
            ->groupBy('purchase_order_lines.product_id');

        $products = Product::query()->with('brand')
            ->leftJoinSub($statusSums, 's', 's.product_id', '=', 'products.id')
            ->leftJoinSub($incoming, 'i', 'i.product_id', '=', 'products.id')
            ->select('products.*', 's.free_qty', 's.reserved_qty', 's.demo_qty', 's.service_qty', 'i.incoming_qty', 'i.next_eta')
            ->where('products.item_group', 'product')
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('products.part_no', 'like', "%$s%")->orWhere('products.name', 'like', "%$s%")))
            ->when($request->brand, fn ($q, $b) => $q->where('products.brand_id', $b))
            ->when(! $request->boolean('all'), fn ($q) => $q->where(fn ($w) => $w->where('s.free_qty', '>', 0)->orWhere('s.reserved_qty', '>', 0)->orWhere('s.demo_qty', '>', 0)->orWhere('s.service_qty', '>', 0)->orWhere('i.incoming_qty', '>', 0)))
            ->orderBy('products.part_no')
            ->paginate(50)->withQueryString();

        $canCost = $request->user()->canDo('products.cost');
        $value = $canCost ? (float) StockUnit::whereIn('status', ['in_stock', 'reserved', 'demo', 'loaned', 'in_service'])->sum(DB::raw('qty * unit_cost')) : null;

        $debts = \App\Models\StockDebt::open()->with('product')->orderBy('created_at')->get();

        $ages = app(\App\Services\StockAge::class)->forProducts($products->pluck('id')->all());

        return view('stock.index', compact('products', 'value', 'canCost', 'debts', 'ages'));
    }

    public function show(Request $request, Product $product)
    {
        $units = $product->stockUnits()->with(['supplier', 'poLine.purchaseOrder', 'reservedProject', 'customer', 'project'])
            ->when(! $request->boolean('history'), fn ($q) => $q->whereNotIn('status', ['delivered', 'written_off']))
            ->orderBy('received_date')->get();
        $age = app(\App\Services\StockAge::class);
        $age->annotate($units);

        // Sales of this part: invoice lines (imported history included), newest first.
        $sales = \App\Models\InvoiceLine::with('invoice.customer')->where('product_id', $product->id)
            ->whereHas('invoice', fn ($q) => $q->where('type', 'invoice')->whereNotIn('status', ['draft', 'cancelled']))
            ->get()->sortByDesc(fn ($l) => $l->invoice->date->toDateString().sprintf('%09d', $l->invoice_id))->take(100)->values();

        return view('stock.show', [
            'sales' => $sales,
            'age' => $age->forProducts([$product->id])[$product->id],
            'product' => $product->load('brand'),
            'units' => $units,
            'summary' => $product->stockSummary(),
            'canCost' => $request->user()->canDo('products.cost'),
            'incoming' => $product->poLines()->with('purchaseOrder.supplier')
                ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', ['approved', 'sent', 'partial'])->where('is_drop_ship', false))
                ->whereColumn('qty_received', '<', 'qty')->orderBy('eta')->get(),
        ]);
    }

    public function incoming(Request $request)
    {
        $lines = PurchaseOrderLine::with(['purchaseOrder.supplier', 'product.brand', 'etaChanges'])
            ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', ['approved', 'sent', 'partial']))
            ->whereColumn('qty_received', '<', 'qty')
            ->when($request->overdue, fn ($q) => $q->whereDate('eta', '<', now()->toDateString()))
            ->orderByRaw('eta IS NULL, eta')->get();

        return view('stock.incoming', compact('lines'));
    }

    public function serial(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $units = $q === '' ? collect() : StockUnit::with([
            'product.brand', 'supplier', 'poLine.purchaseOrder', 'deliveryLine.deliveryOrder', 'customer', 'project', 'reservedProject', 'loans', 'movements.user',
        ])->where('serial_no', 'like', "%$q%")->limit(20)->get();

        return view('stock.serial', ['units' => $units, 'q' => $q, 'canCost' => $request->user()->canDo('products.cost')]);
    }
}
