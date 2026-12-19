<?php

namespace App\Http\Controllers;

use App\Models\DeliveryOrder;
use App\Models\Invoice;
use App\Models\PaymentTerm;
use App\Models\SalesOrder;
use App\Services\BillingService;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function __construct(private BillingService $billing) {}

    public function index(Request $request)
    {
        $invoices = Invoice::with(['customer', 'salesOrder'])
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('number', 'like', "%$s%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$s%"))->orWhereHas('salesOrder', fn ($o) => $o->where('customer_po_no', 'like', "%$s%"))))
            ->when($request->type, fn ($q, $t) => $q->where('type', $t))
            ->when($request->status === 'overdue', fn ($q) => $q->where('type', 'invoice')->whereIn('status', ['issued', 'partial'])->whereDate('due_date', '<', now()))
            ->when($request->status === 'open', fn ($q) => $q->whereIn('status', ['issued', 'partial']))
            ->when($request->status === 'paid', fn ($q) => $q->where('status', 'paid'))
            ->latest('date')->latest('id')->paginate(25)->withQueryString();
        $toInvoice = SalesOrder::with('customer')->whereIn('status', ['delivered', 'partial_delivered', 'open'])
            ->whereHas('lines', fn ($l) => $l->whereColumn('qty_invoiced', '<', 'qty_delivered'))->latest('id')->limit(30)->get();
        $outstanding = Invoice::where('type', 'invoice')->whereIn('status', ['issued', 'partial'])->selectRaw('sum(expected_payment - paid_amount - credit_amount) as bal')->value('bal');

        return view('invoices.index', compact('invoices', 'toInvoice', 'outstanding'));
    }

    public function show(Invoice $invoice)
    {
        $invoice->load(['customer', 'salesOrder.paymentTerms', 'project', 'lines', 'allocations.payment', 'withholdings', 'proforma', 'deliveryOrder', 'paymentTerm']);
        $converted = $invoice->isProforma() ? Invoice::where('proforma_id', $invoice->id)->first() : null;

        return view('invoices.show', ['inv' => $invoice, 'converted' => $converted]);
    }

    public function print(Invoice $invoice)
    {
        $invoice->load(['customer', 'salesOrder', 'project', 'lines', 'deliveryOrder']);

        return view('invoices.print', ['inv' => $invoice]);
    }

    public function proforma(Request $request, SalesOrder $order)
    {
        $data = $request->validate(['payment_term_id' => ['nullable', 'exists:payment_terms,id'], 'date' => ['required', 'date']]);
        $term = ! empty($data['payment_term_id']) ? PaymentTerm::where('termable_type', $order->getMorphClass())->where('termable_id', $order->id)->findOrFail($data['payment_term_id']) : null;
        $pi = $this->billing->proforma($order, $term, $data['date'], $request->user());

        return redirect()->route('invoices.show', $pi)->with('status', __('PI :no issued.', ['no' => $pi->number]));
    }

    public function store(Request $request, SalesOrder $order)
    {
        $data = $request->validate(['date' => ['required', 'date'], 'delivery_order_id' => ['nullable', 'exists:delivery_orders,id'], 'allow_partial' => ['nullable', 'boolean']]);
        $do = ! empty($data['delivery_order_id']) ? DeliveryOrder::with('lines')->where('sales_order_id', $order->id)->findOrFail($data['delivery_order_id']) : null;
        $inv = $this->billing->invoiceOrder($order, $data['date'], $request->user(), $do, ! empty($data['allow_partial']));

        return redirect()->route('invoices.show', $inv)->with('status', __('Invoice :no issued.', ['no' => $inv->number]));
    }

    public function convert(Request $request, Invoice $invoice)
    {
        $data = $request->validate(['date' => ['required', 'date'], 'issue_faktur' => ['nullable', 'boolean']]);
        $inv = $this->billing->fromProforma($invoice, $data['date'], $request->user(), (bool) ($data['issue_faktur'] ?? false));

        return redirect()->route('invoices.show', $inv)->with('status', __('Invoice :no issued.', ['no' => $inv->number]));
    }

    public function faktur(Request $request, Invoice $invoice)
    {
        $data = $request->validate(['faktur_no' => ['nullable', 'string', 'max:50'], 'faktur_date' => ['nullable', 'date'], 'issue_faktur' => ['nullable', 'boolean']]);
        $invoice->update(['faktur_no' => $data['faktur_no'] ?? null, 'faktur_date' => $data['faktur_date'] ?? null, 'issue_faktur' => (bool) ($data['issue_faktur'] ?? false)]);

        return back()->with('status', __('Saved.'));
    }

    public function withholding(Request $request, Invoice $invoice, int $withholding)
    {
        $data = $request->validate(['certificate_no' => ['required', 'string', 'max:100'], 'certificate_date' => ['required', 'date']]);
        $invoice->withholdings()->findOrFail($withholding)->update($data + ['status' => 'received']);

        return back()->with('status', __('Bukti potong recorded.'));
    }

    public function cancel(Request $request, Invoice $invoice)
    {
        abort_unless($request->user()->isSuperuser(), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->billing->cancel($invoice, $data['reason']);

        return back()->with('status', __('Invoice cancelled.'));
    }
}
