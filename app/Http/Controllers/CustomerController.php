<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $customers = Customer::withCount('sites')
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%")->orWhere('customer_group', 'like', "%$s%")->orWhere('npwp', 'like', "%$s%")))
            ->when($request->status !== 'all', fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('customers.index', compact('customers'));
    }

    public function show(Customer $customer)
    {
        $customer->load(['sites', 'sales']);

        return view('customers.show', compact('customer'));
    }

    public function create()
    {
        return view('customers.form', ['customer' => new Customer(['withholds_pph23' => true, 'is_active' => true, 'type' => 'end_user']), 'salesUsers' => $this->salesUsers()]);
    }

    public function store(Request $request)
    {
        $customer = Customer::create($this->validated($request));

        return redirect()->route('customers.show', $customer)->with('status', __('Customer saved.'));
    }

    public function edit(Customer $customer)
    {
        return view('customers.form', ['customer' => $customer, 'salesUsers' => $this->salesUsers()]);
    }

    public function update(Request $request, Customer $customer)
    {
        $customer->update($this->validated($request, $customer));

        return redirect()->route('customers.show', $customer)->with('status', __('Customer saved.'));
    }

    public function storeSite(Request $request, Customer $customer)
    {
        $customer->sites()->create($this->validatedSite($request));

        return back()->with('status', __('Delivery site added.'));
    }

    public function updateSite(Request $request, Customer $customer, CustomerSite $site)
    {
        abort_unless($site->customer_id === $customer->id, 404);
        $site->update($this->validatedSite($request) + ['is_active' => $request->boolean('is_active', true)]);

        return back()->with('status', __('Delivery site saved.'));
    }

    private function validated(Request $request, ?Customer $customer = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('customers')->ignore($customer)],
            'name' => ['required', 'string', 'max:255'],
            'customer_group' => ['nullable', 'string', 'max:255'],
            'type' => ['required', 'in:end_user,reseller,government,individual'],
            'npwp' => ['nullable', 'string', 'max:30'],
            'nik' => ['nullable', 'string', 'max:30'],
            'id_tku' => ['nullable', 'string', 'max:30'],
            'tax_address' => ['nullable', 'string', 'max:1000'],
            'billing_address' => ['nullable', 'string', 'max:1000'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'payment_term_days' => ['required', 'integer', 'min:0', 'max:365'],
            'sales_user_id' => ['nullable', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        foreach (['withholds_pph23', 'is_wapu', 'withholds_pph22', 'invoice_per_do', 'is_active'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        return $data;
    }

    private function validatedSite(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'pic_name' => ['nullable', 'string', 'max:255'],
            'pic_phone' => ['nullable', 'string', 'max:50'],
            'pic_email' => ['nullable', 'email', 'max:255'],
        ]);
    }

    private function salesUsers()
    {
        return User::active()->withRole('sales')->orderBy('name')->get();
    }

    /** Superuser: this customer is a duplicate of another one; move everything there and remove it. */
    public function merge(Request $request, Customer $customer, \App\Services\CustomerMerger $merger)
    {
        $data = $request->validate(['into' => ['required', 'integer', 'exists:customers,id', Rule::notIn([$customer->id])]]);
        $keep = $merger->merge($customer, Customer::findOrFail($data['into']));

        return redirect()->route('customers.show', $keep)->with('status', __(':name merged into this customer.', ['name' => $customer->name]));
    }
}
