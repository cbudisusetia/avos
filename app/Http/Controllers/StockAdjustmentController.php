<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockAdjustment;
use App\Services\StockAdjustmentService;
use Illuminate\Http\Request;

/** Stock corrections after a count, approved by a superuser. */
class StockAdjustmentController extends Controller
{
    public function __construct(private StockAdjustmentService $service) {}

    public function index()
    {
        $adjustments = StockAdjustment::with(['creator', 'lines.product'])->latest('date')->latest('id')->paginate(25);

        return view('stock.adjustments.index', compact('adjustments'));
    }

    public function create()
    {
        return view('stock.adjustments.create', ['products' => Product::where('is_active', true)->orderBy('part_no')->get(['part_no', 'name', 'is_serial_tracked'])]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'rows' => ['required', 'array'],
            'rows.*.part_no' => ['nullable', 'string', 'max:100'],
            'rows.*.counted' => ['nullable', 'numeric', 'min:0'],
            'rows.*.missing' => ['nullable', 'string', 'max:5000'],
            'rows.*.found' => ['nullable', 'string', 'max:5000'],
        ]);
        $adj = $this->service->propose($data, $data['rows'], $request->user());

        return redirect()->route('stock-adjustments.show', $adj)->with('status', $adj->status === 'approved' ? __('Stock corrected.') : __('Sent to a superuser for approval.'));
    }

    public function show(Request $request, StockAdjustment $adjustment)
    {
        $adjustment->load(['lines.product', 'lines.unit', 'creator', 'approver']);

        return view('stock.adjustments.show', ['adj' => $adjustment, 'canCost' => $request->user()->can('products.cost')]);
    }

    public function decide(Request $request, StockAdjustment $adjustment)
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->service->decide($adjustment, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'approve' ? __('Stock corrected.') : __('Correction rejected.'));
    }
}
