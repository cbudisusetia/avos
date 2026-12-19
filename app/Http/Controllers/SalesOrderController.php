<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\SalesService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Customer POs: simple orders (PO/DO/INV) or projects (with BAST). */
class SalesOrderController extends Controller
{
    public function __construct(private SalesService $sales) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $orders = SalesOrder::with(['customer', 'endUser', 'project', 'sales'])
            ->when(! $u->isSuperuser() && ! $u->hasRole('operations'), fn ($q) => $q->where('sales_user_id', $u->id))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('customer_po_no', 'like', "%$s%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$s%"))->orWhereHas('endUser', fn ($c) => $c->where('name', 'like', "%$s%"))->orWhereHas('project', fn ($p) => $p->where('code', 'like', "%$s%"))))
            ->when($request->kind, fn ($q, $k) => $q->where('kind', $k))
            ->latest('customer_po_date')->latest('id')->paginate(25)->withQueryString();

        return view('orders.index', compact('orders'));
    }

    public function create(Request $request)
    {
        $quotation = $request->quotation ? Quotation::with(['lines', 'customer', 'paymentTerms'])->findOrFail($request->quotation) : null;
        $customerId = $quotation?->customer_id ?? $request->customer;

        return view('orders.create', [
            'quotation' => $quotation,
            'customers' => Customer::active()->with('sites')->orderBy('name')->get(),
            'customerId' => $customerId,
            'overdue' => $customerId ? Customer::find($customerId)?->overdueInvoices()->count() : 0,
            'projects' => Project::whereNotIn('status', ['closed', 'cancelled'])->orderByDesc('id')->get(),
            'pms' => User::active()->withRole('project_manager')->orderBy('name')->get(),
            'products' => Product::with('brand')->where('is_active', true)->orderBy('part_no')->get(),
            'terms' => $quotation?->paymentTerms->toArray() ?? SalesService::templateTerms('full_do_14'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'quotation_id' => ['nullable', 'exists:quotations,id'],
            'customer_id' => ['required', 'exists:customers,id'],
            'site_id' => ['nullable', 'string'],
            'new_site_name' => ['nullable', 'required_if:site_id,new', 'string', 'max:255'],
            'new_site_address' => ['nullable', 'required_if:site_id,new', 'string', 'max:1000'],
            'end_user_id' => ['nullable', 'exists:customers,id', 'different:customer_id'],
            'customer_po_no' => ['required', 'string', 'max:100'],
            'customer_po_date' => ['required', 'date'],
            'kind' => ['required', 'in:simple,project'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'project_name' => ['nullable', 'string', 'max:255'],
            'pm_user_id' => ['nullable', 'exists:users,id'],
            'est_start_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'overdue_override' => ['nullable', 'boolean'],
            'po_file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
            'lines' => ['required_without:quotation_id', 'array'],
            'lines.*.item_group' => ['required_with:lines', 'in:product,service'],
            'lines.*.part_no' => ['nullable', 'string', 'max:100'],
            'lines.*.brand' => ['nullable', 'string', 'max:100'],
            'lines.*.description' => ['required_with:lines', 'string', 'max:2000'],
            'lines.*.qty' => ['required_with:lines', 'numeric', 'gt:0'],
            'lines.*.uom' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => ['required_with:lines', 'numeric', 'min:0'],
            'lines.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'pterms' => ['nullable', 'array'],
            'pterms.*.percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pterms.*.trigger' => ['nullable', 'in:order,before_delivery,do,bast,fixed_date'],
        ]);
        if (SalesOrder::where('customer_id', $data['customer_id'])->where('customer_po_no', $data['customer_po_no'])->exists()) {
            throw ValidationException::withMessages(['customer_po_no' => __('This customer PO number is already entered.')]);
        }
        $q = ! empty($data['quotation_id']) ? Quotation::with('lines', 'paymentTerms')->find($data['quotation_id']) : null;
        $terms = array_values(array_filter($data['pterms'] ?? [], fn ($t) => ! empty($t['label']) && ! empty($t['trigger'])));
        if (! $q && $terms && abs(array_sum(array_column($terms, 'percent')) - 100) > 0.01) {
            throw ValidationException::withMessages(['pterms' => __('Payment terms must add up to 100%.')]);
        }
        if ($q) {
            $data['customer_id'] = $q->customer_id;
            abort_unless(in_array($q->status, ['approved', 'sent'], true), 422, __('Only an approved quotation can become an order.'));
        }
        \App\Models\CustomerSite::resolveFromForm($data);

        $order = $this->sales->createOrder(collect($data)->except(['lines', 'pterms', 'po_file'])->all(), $q, $data['lines'] ?? [], $q ? [] : $terms, $request->user());

        if ($request->hasFile('po_file')) {
            $this->attach($order, $request->file('po_file'), 'customer_po');
        }

        return redirect()->route('orders.show', $order)->with('status', $order->project ? __('Customer PO saved. Project :code created.', ['code' => $order->project->code]) : __('Customer PO saved.'));
    }

    public function show(SalesOrder $order)
    {
        $this->authorizeView($order);
        $order->load(['customer', 'site', 'project', 'quotation', 'sales', 'lines.product', 'paymentTerms', 'deliveryOrders', 'invoices', 'purchaseOrders.supplier', 'attachments']);

        return view('orders.show', ['order' => $order, 'marginPct' => $this->sales->marginPct($order)]);
    }

    public function upload(Request $request, SalesOrder $order)
    {
        $this->authorizeView($order);
        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png']]);
        $this->attach($order, $request->file('file'), $request->input('category', 'customer_po'));

        return back()->with('status', __('File uploaded.'));
    }

    private function attach($model, $file, string $category): void
    {
        $path = $file->store('attachments/'.now()->format('Y/m'), 'local');
        $model->attachments()->create([
            'category' => $category, 'original_name' => $file->getClientOriginalName(), 'disk' => 'local', 'path' => $path,
            'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'uploaded_by' => auth()->id(),
        ]);
    }

    private function authorizeView(SalesOrder $o): void
    {
        $u = auth()->user();
        abort_unless($u->isSuperuser() || $u->hasRole('operations') || $o->sales_user_id === $u->id || ($o->project && $o->project->pm_user_id === $u->id), 403);
    }

    public function cancel(Request $request, SalesOrder $order, \App\Services\OrderCancellation $cancel)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000'], 'penalty' => ['required', 'numeric', 'min:0'], 'penalty_ppn' => ['nullable', 'boolean']]);
        $cancel->request($order, $data['reason'], (float) $data['penalty'], $request->boolean('penalty_ppn'), $request->user());

        return back()->with('status', $order->fresh()->status === 'cancelled' ? __('Customer PO cancelled.') : __('Cancellation sent to a superuser for approval.'));
    }

    public function decideCancel(Request $request, SalesOrder $order, \App\Services\OrderCancellation $cancel)
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:1000']]);
        $cancel->decide($order, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'approve' ? __('Customer PO cancelled.') : __('Cancellation rejected.'));
    }
}
