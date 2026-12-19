@extends('layouts.app')
@section('title', $customer->exists ? $customer->name : __('New customer'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ $customer->exists ? __('Edit customer') : __('New customer') }}</h1></div></div>
<form method="POST" action="{{ $customer->exists ? route('customers.update', $customer) : route('customers.store') }}" class="stack">
  @csrf @if($customer->exists) @method('PUT') @endif
  <div class="card"><div class="card-head"><h2>{{ __('Bill-to (legal entity)') }}</h2></div><div class="card-body form-grid">
    <x-field name="code" :label="__('Customer code')" :value="$customer->code" required placeholder="CUST-001"/>
    <x-field name="name" :label="__('Registered name')" :value="$customer->name" required :hint="__('As on NPWP. Used on invoices and faktur pajak.')"/>
    <x-field name="customer_group" :label="__('Customer group')" :value="$customer->customer_group" :hint="__('Companies in one group can share a project.')"/>
    <x-field name="type" type="select" :label="__('Type')" :value="$customer->type" required :options="['end_user' => __('End user'), 'reseller' => __('Reseller'), 'government' => __('Government / BUMN'), 'individual' => __('Individual')]"/>
    <x-field name="email" type="email" :label="__('Email')" :value="$customer->email"/>
    <x-field name="phone" :label="__('Phone')" :value="$customer->phone"/>
    <x-field name="billing_address" type="textarea" class="full" :label="__('Bill-to address')" :value="$customer->billing_address" :hint="__('Printed on PI, invoice and DO. Delivery addresses are kept per site.')"/>
    <x-field name="sales_user_id" type="select" :label="__('Account manager')" :value="$customer->sales_user_id" :options="$salesUsers->pluck('name', 'id')"/>
    <x-field name="payment_term_days" type="number" min="0" :label="__('Payment term (days)')" :value="$customer->payment_term_days ?? 0" required :hint="__('0 = cash / DP: proforma first. More than 0 = credit: invoice with the DO.')"/>
  </div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Tax (Coretax)') }}</h2></div><div class="card-body form-grid">
    <x-field name="npwp" :label="__('NPWP')" :value="$customer->npwp"/>
    <x-field name="nik" :label="__('NIK (individuals)')" :value="$customer->nik"/>
    <x-field name="id_tku" :label="__('ID TKU')" :value="$customer->id_tku"/>
    <x-field name="tax_address" type="textarea" class="full" :label="__('NPWP address (DJP)')" :value="$customer->tax_address" :hint="__('Reference only, filled from the faktur pajak. Coretax uses the address DJP holds for the NPWP.')"/>
    <div class="field full checks">
      <x-check name="withholds_pph23" :label="__('Withholds PPh 23 on services')" :checked="$customer->withholds_pph23"/>
      <x-check name="is_wapu" :label="__('VAT collector (WAPU / BUMN)')" :checked="$customer->is_wapu"/>
      <x-check name="withholds_pph22" :label="__('Withholds PPh 22 on goods')" :checked="$customer->withholds_pph22"/>
      <x-check name="invoice_per_do" :label="__('Invoice per DO (instead of one per PO)')" :checked="$customer->invoice_per_do"/>
      <x-check name="is_active" :label="__('Active')" :checked="$customer->is_active"/>
    </div>
    <x-field name="notes" type="textarea" class="full" :label="__('Notes')" :value="$customer->notes"/>
  </div></div>
  <div class="actions"><button class="btn primary" type="submit">{{ __('Save') }}</button><a class="btn" href="{{ $customer->exists ? route('customers.show', $customer) : route('customers.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
