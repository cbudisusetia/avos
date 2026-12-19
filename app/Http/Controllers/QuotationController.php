<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Services\SalesService;
use Illuminate\Http\Request;

class QuotationController extends Controller
{
    public function __construct(private SalesService $sales) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $quotes = Quotation::with(['customer', 'sales'])
            ->when(! $u->isSuperuser() && ! $u->hasRole('operations'), fn ($q) => $q->where('sales_user_id', $u->id))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('number', 'like', "%$s%")->orWhere('subject', 'like', "%$s%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$s%"))))
            ->when($request->status, fn ($q, $st) => $q->where('status', $st), fn ($q) => $q->where('status', '!=', 'superseded'))
            ->latest('date')->latest('id')->paginate(25)->withQueryString();

        return view('quotations.index', compact('quotes'));
    }

    public function create(Request $request)
    {
        $q = new Quotation(['date' => now()->toDateString(), 'valid_until' => now()->addDays(14)->toDateString(), 'customer_id' => $request->customer,
            'terms' => "Franco Jakarta, IDR.\nValidity: 14 days.\nWarranty: as per principal.\nCancellation of indent items: 30% penalty.\nExcludes cabling and civil works unless stated."]);

        return view('quotations.form', $this->formData($q, SalesService::templateTerms('full_do_14')));
    }

    public function store(Request $request)
    {
        [$header, $lines, $terms] = $this->validated($request);
        $q = $this->sales->saveQuotation(new Quotation, $header, $lines, $terms, $request->user());
        if ($request->input('action') === 'submit') {
            $this->sales->submitQuotation($q, $request->user());
        }

        return redirect()->route('quotations.show', $q)->with('status', __('Quotation saved.'));
    }

    public function show(Quotation $quotation)
    {
        $this->authorizeView($quotation);
        $quotation->load(['customer', 'site', 'sales', 'approver', 'lines.product', 'paymentTerms', 'salesOrders', 'parent']);
        $history = Quotation::where(fn ($w) => $w->where('id', $quotation->parent_id ?? $quotation->id)->orWhere('parent_id', $quotation->parent_id ?? $quotation->id))->orderBy('revision')->get();

        return view('quotations.show', ['q' => $quotation, 'history' => $history, 'marginPct' => $this->sales->marginPct($quotation)]);
    }

    public function edit(Quotation $quotation)
    {
        $this->authorizeView($quotation);
        abort_unless(in_array($quotation->status, ['draft', 'rejected'], true), 403);

        return view('quotations.form', $this->formData($quotation->load('lines', 'paymentTerms'), $quotation->paymentTerms->toArray()));
    }

    public function update(Request $request, Quotation $quotation)
    {
        $this->authorizeView($quotation);
        [$header, $lines, $terms] = $this->validated($request);
        $q = $this->sales->saveQuotation($quotation, $header, $lines, $terms, $request->user());
        if ($request->input('action') === 'submit') {
            $this->sales->submitQuotation($q, $request->user());
        }

        return redirect()->route('quotations.show', $q)->with('status', __('Quotation saved.'));
    }

    public function submit(Request $request, Quotation $quotation)
    {
        $this->authorizeView($quotation);
        $q = $this->sales->submitQuotation($quotation, $request->user());

        return back()->with('status', $q->status === 'approved' ? __('Quotation approved: :no', ['no' => $q->number]) : __('Quotation sent for approval.'));
    }

    public function approve(Request $request, Quotation $quotation)
    {
        $q = $this->sales->approveQuotation($quotation, $request->user(), $request->input('note'));

        return back()->with('status', __('Quotation approved: :no', ['no' => $q->number]));
    }

    public function reject(Request $request, Quotation $quotation)
    {
        $request->validate(['note' => ['required', 'string', 'max:500']]);
        $this->sales->rejectQuotation($quotation, $request->user(), $request->note);

        return back()->with('status', __('Quotation rejected.'));
    }

    public function markSent(Quotation $quotation)
    {
        $this->authorizeView($quotation);
        abort_unless($quotation->status === 'approved', 422);
        $quotation->update(['status' => 'sent']);

        return back()->with('status', __('Marked as sent to customer.'));
    }

    public function markLost(Request $request, Quotation $quotation)
    {
        $this->authorizeView($quotation);
        $quotation->update(['status' => 'lost', 'notes' => trim($quotation->notes."\n".__('Lost').': '.$request->input('reason'))]);

        return back()->with('status', __('Quotation marked as lost.'));
    }

    public function revise(Request $request, Quotation $quotation)
    {
        $this->authorizeView($quotation);
        $rev = $this->sales->revise($quotation->load('lines', 'paymentTerms'), $request->user());

        return redirect()->route('quotations.edit', $rev)->with('status', __('Revision :n created.', ['n' => $rev->revision]));
    }

    public function print(Quotation $quotation)
    {
        $this->authorizeView($quotation);
        abort_unless($quotation->number, 404);

        return view('quotations.print', ['q' => $quotation->load(['customer', 'site', 'sales', 'lines', 'paymentTerms'])]);
    }

    public function excel(Quotation $quotation)
    {
        $this->authorizeView($quotation);
        abort_unless($quotation->number, 404);
        $quotation->load(['customer', 'lines']);
        $name = str_replace('/', '-', $quotation->displayNumber()).'.xls';

        // HTML table served as Excel: opens directly in Excel without extra libraries.
        return response()->view('quotations.excel', ['q' => $quotation])
            ->header('Content-Type', 'application/vnd.ms-excel; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="'.$name.'"');
    }

    private function authorizeView(Quotation $q): void
    {
        $u = auth()->user();
        abort_unless($u->isSuperuser() || $u->hasRole('operations') || $q->sales_user_id === $u->id, 403);
    }

    private function formData(Quotation $q, array $terms): array
    {
        return [
            'q' => $q,
            'terms' => $terms,
            'customers' => Customer::active()->with('sites')->orderBy('name')->get(),
            'salesUsers' => User::active()->withRole('sales')->orderBy('name')->get(),
            'products' => Product::with('brand', 'category')->where('is_active', true)->orderBy('part_no')->get(),
            'templates' => array_keys(SalesService::TERM_TEMPLATES),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            ...\App\Models\CustomerSite::FORM_RULES,
            'attention' => ['nullable', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'sales_user_id' => ['nullable', 'exists:users,id'],
            'date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:date'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_group' => ['required', 'in:product,service'],
            'lines.*.brand' => ['nullable', 'string', 'max:100'],
            'lines.*.part_no' => ['nullable', 'string', 'max:100'],
            'lines.*.description' => ['required', 'string', 'max:2000'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.uom' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0'],
            'lines.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'lines.*.availability' => ['nullable', 'string', 'max:30'],
            'pterms' => ['nullable', 'array'],
            'pterms.*.label' => ['nullable', 'string', 'max:255'],
            'pterms.*.percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pterms.*.trigger' => ['nullable', 'in:order,before_delivery,do,bast,fixed_date'],
            'pterms.*.offset_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'pterms.*.is_down_payment' => ['nullable', 'boolean'],
        ]);
        \App\Models\CustomerSite::resolveFromForm($data);
        $user = $request->user();
        if (! $user->isSuperuser() || empty($data['sales_user_id'])) {
            $data['sales_user_id'] = $user->hasRole('sales') ? $user->id : ($data['sales_user_id'] ?? $user->id);
        }
        $terms = array_values(array_filter($data['pterms'] ?? [], fn ($t) => ! empty($t['label']) && ! empty($t['trigger'])));
        $pct = array_sum(array_column($terms, 'percent'));
        if ($terms && abs($pct - 100) > 0.01) {
            throw \Illuminate\Validation\ValidationException::withMessages(['pterms' => __('Payment terms must add up to 100%.')]);
        }

        return [collect($data)->except(['lines', 'pterms'])->all(), $data['lines'], $terms];
    }
}
