<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\PurchasingService;
use Illuminate\Http\Request;

class PurchaseOrderController extends Controller
{
    public function __construct(private PurchasingService $service) {}

    public function index(Request $request)
    {
        $orders = PurchaseOrder::with(['supplier', 'creator'])
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('number', 'like', "%$s%")->orWhere('supplier_quote_no', 'like', "%$s%")
                ->orWhereHas('supplier', fn ($x) => $x->where('name', 'like', "%$s%"))))
            ->when($request->status, fn ($q, $st) => $q->where('status', $st))
            ->latest('date')->latest('id')->paginate(25)->withQueryString();

        return view('purchase-orders.index', compact('orders'));
    }

    public function create(Request $request)
    {
        $po = new PurchaseOrder([
            'date' => now()->toDateString(),
            'warehouse_id' => Warehouse::where('is_active', true)->value('id'),
            'supplier_id' => $request->supplier,
        ]);

        return view('purchase-orders.form', $this->formData($po));
    }

    public function store(Request $request)
    {
        [$header, $lines] = $this->validated($request);
        $po = $this->service->save(new PurchaseOrder, $header, $lines, $request->user());

        if ($request->input('action') === 'submit') {
            $this->service->submit($po, $request->user());
        }

        return redirect()->route('purchase-orders.show', $po)->with('status', __('Supplier PO saved.'));
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['supplier', 'lines.product.brand', 'lines.etaChanges.user', 'receipts.lines.product', 'receipts.receiver', 'creator', 'approver', 'project', 'customer', 'supplierInvoices.payments']);

        return view('purchase-orders.show', ['po' => $purchaseOrder]);
    }

    public function edit(PurchaseOrder $purchaseOrder)
    {
        abort_unless(in_array($purchaseOrder->status, ['draft', 'rejected'], true), 403, __('Only draft POs can be edited.'));

        return view('purchase-orders.form', $this->formData($purchaseOrder->load('lines.product.brand')));
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder)
    {
        [$header, $lines] = $this->validated($request);
        $po = $this->service->save($purchaseOrder, $header, $lines, $request->user());
        if ($request->input('action') === 'submit') {
            $this->service->submit($po, $request->user());
        }

        return redirect()->route('purchase-orders.show', $po)->with('status', __('Supplier PO saved.'));
    }

    public function submit(Request $request, PurchaseOrder $purchaseOrder)
    {
        $po = $this->service->submit($purchaseOrder, $request->user());

        return back()->with('status', $po->status === 'approved' ? __('PO approved: :no', ['no' => $po->number]) : __('PO sent for superuser approval.'));
    }

    public function approve(Request $request, PurchaseOrder $purchaseOrder)
    {
        $po = $this->service->approve($purchaseOrder, $request->user(), $request->input('note'));

        return back()->with('status', __('PO approved: :no', ['no' => $po->number]));
    }

    public function reject(Request $request, PurchaseOrder $purchaseOrder)
    {
        $request->validate(['note' => ['required', 'string', 'max:500']]);
        $this->service->reject($purchaseOrder, $request->user(), $request->note);

        return back()->with('status', __('PO rejected and returned to draft for changes.'));
    }

    public function markSent(PurchaseOrder $purchaseOrder)
    {
        abort_unless($purchaseOrder->status === 'approved', 422);
        $purchaseOrder->update(['status' => 'sent']);

        return back()->with('status', __('PO marked as sent to supplier.'));
    }

    public function cancel(Request $request, PurchaseOrder $purchaseOrder)
    {
        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        abort_if(! $request->user()->isSuperuser() && $purchaseOrder->number !== null, 403, __('Only a superuser can cancel an issued PO.'));
        $this->service->cancel($purchaseOrder, $request->user(), $request->reason);

        return back()->with('status', __('PO cancelled.'));
    }

    public function updateEta(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderLine $line)
    {
        abort_unless($line->purchase_order_id === $purchaseOrder->id, 404);
        $data = $request->validate(['eta' => ['nullable', 'date'], 'reason' => ['nullable', 'string', 'max:255']]);
        $this->service->updateEta($line, $data['eta'] ?? null, $data['reason'] ?? null, $request->user());

        return back()->with('status', __('ETA updated.'));
    }

    public function print(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['supplier', 'lines.product.brand', 'warehouse', 'approver']);

        return view('purchase-orders.print', ['po' => $purchaseOrder]);
    }

    private function formData(PurchaseOrder $po): array
    {
        return [
            'po' => $po,
            'suppliers' => Supplier::active()->orderBy('name')->get(),
            'warehouses' => Warehouse::where('is_active', true)->get(),
            'projects' => Project::whereNotIn('status', ['closed', 'cancelled'])->orderByDesc('id')->get(),
            'products' => Product::with('brand')->where('is_active', true)->orderBy('part_no')->get(['id', 'part_no', 'name', 'uom', 'brand_id']),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'supplier_quote_no' => ['nullable', 'string', 'max:100'],
            'date' => ['required', 'date'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'payment_term_days' => ['required', 'integer', 'min:0', 'max:365'],
            'payment_terms_text' => ['nullable', 'string', 'max:255'],
            'dp_amount' => ['nullable', 'numeric', 'min:0'],
            'is_drop_ship' => ['nullable', 'boolean'],
            'ship_to_name' => ['required_if:is_drop_ship,1', 'nullable', 'string', 'max:255'],
            'ship_to_address' => ['required_if:is_drop_ship,1', 'nullable', 'string', 'max:1000'],
            'ship_to_pic' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.part_no' => ['required', 'string', 'max:100'],
            'lines.*.brand' => ['nullable', 'string', 'max:100'],
            'lines.*.description' => ['nullable', 'string', 'max:2000'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.uom' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'lines.*.availability' => ['required', 'in:ready,indent'],
            'lines.*.eta' => ['nullable', 'date', 'required_if:lines.*.availability,indent'],
        ], [
            'lines.*.eta.required_if' => __('Indent lines need an ETA.'),
        ]);

        $dropShip = $request->boolean('is_drop_ship');
        $header = [
            'supplier_id' => $data['supplier_id'],
            'supplier_quote_no' => $data['supplier_quote_no'] ?? null,
            'date' => $data['date'],
            'warehouse_id' => $dropShip ? null : ($data['warehouse_id'] ?? null),
            'project_id' => $data['project_id'] ?? null,
            'payment_term_days' => $data['payment_term_days'],
            'payment_terms_text' => $data['payment_terms_text'] ?? null,
            'dp_amount' => $data['dp_amount'] ?? 0,
            'is_drop_ship' => $dropShip,
            'ship_to' => $dropShip ? ['name' => $data['ship_to_name'], 'address' => $data['ship_to_address'], 'pic' => $data['ship_to_pic'] ?? null] : null,
            'notes' => $data['notes'] ?? null,
        ];

        return [$header, $data['lines']];
    }
}
