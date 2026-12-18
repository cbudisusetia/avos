<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\SupplierInvoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Supplier invoices against POs, due dates and payments (feeds supplier payment reminders). */
class SupplierInvoiceController extends Controller
{
    public function index(Request $request)
    {
        $invoices = SupplierInvoice::with(['supplier', 'purchaseOrder'])
            ->when($request->status === 'open' || ! $request->status, fn ($q) => $q->whereIn('status', ['unpaid', 'partial']))
            ->when($request->status && $request->status !== 'open', fn ($q) => $q->where('status', $request->status))
            ->orderBy('due_date')->paginate(30)->withQueryString();

        return view('supplier-invoices.index', compact('invoices'));
    }

    public function store(Request $request, PurchaseOrder $purchaseOrder)
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:100', Rule::unique('supplier_invoices')->where('supplier_id', $purchaseOrder->supplier_id)],
            'date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:date'],
            'subtotal' => ['required', 'numeric', 'min:0'],
            'ppn' => ['required', 'numeric', 'min:0'],
            'tax_invoice_no' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['due_date'] ??= now()->parse($data['date'])->addDays($purchaseOrder->payment_term_days)->toDateString();
        $data['total'] = $data['subtotal'] + $data['ppn'];
        $data['supplier_id'] = $purchaseOrder->supplier_id;
        $data['dp_deducted'] = min((float) $purchaseOrder->dp_amount, $data['total']);
        $purchaseOrder->supplierInvoices()->create($data);

        return back()->with('status', __('Supplier invoice recorded.'));
    }

    public function pay(Request $request, SupplierInvoice $supplierInvoice)
    {
        $outstanding = (float) $supplierInvoice->total - (float) $supplierInvoice->dp_deducted - (float) $supplierInvoice->paid_amount;
        $data = $request->validate([
            'date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:'.max($outstanding, 0)],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($supplierInvoice, $data, $request) {
            $supplierInvoice->payments()->create($data + ['created_by' => $request->user()->id]);
            $paid = (float) $supplierInvoice->paid_amount + (float) $data['amount'];
            $due = (float) $supplierInvoice->total - (float) $supplierInvoice->dp_deducted;
            $supplierInvoice->update(['paid_amount' => $paid, 'status' => $paid + 0.005 >= $due ? 'paid' : 'partial']);
        });

        return back()->with('status', __('Payment recorded.'));
    }
}
