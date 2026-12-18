<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\BillingService;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(private BillingService $billing) {}

    public function index()
    {
        $payments = Payment::with(['customer', 'allocations.invoice'])->latest('date')->latest('id')->paginate(25);

        return view('payments.index', compact('payments'));
    }

    public function create(Request $request)
    {
        $customer = $request->customer ? Customer::findOrFail($request->customer) : null;
        $open = $customer ? Invoice::where('customer_id', $customer->id)->whereIn('status', ['issued', 'partial'])->orderBy('due_date')->get() : collect();
        $customers = Customer::whereHas('invoices', fn ($q) => $q->whereIn('status', ['issued', 'partial']))->orderBy('name')->get();

        return view('payments.create', compact('customer', 'open', 'customers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'bank_account' => ['nullable', 'string', 'max:100'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'allocations' => ['required', 'array'],
            'allocations.*.amount' => ['nullable', 'numeric', 'min:0'],
            'allocations.*.write_off' => ['nullable', 'numeric', 'min:0'],
            'allocations.*.note' => ['nullable', 'string', 'max:255'],
        ]);
        $this->billing->recordPayment(Customer::findOrFail($data['customer_id']), collect($data)->except(['customer_id', 'allocations'])->all(), $data['allocations'], $request->user());

        return redirect()->route('payments.index')->with('status', __('Payment recorded.'));
    }
}
