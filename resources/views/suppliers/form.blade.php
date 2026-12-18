@extends('layouts.app')
@section('title', $supplier->exists ? $supplier->name : __('New supplier'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ $supplier->exists ? __('Edit supplier') : __('New supplier') }}</h1></div></div>
<form method="POST" action="{{ $supplier->exists ? route('suppliers.update', $supplier) : route('suppliers.store') }}" class="stack">
  @csrf @if($supplier->exists) @method('PUT') @endif
  <div class="card"><div class="card-body form-grid">
    <x-field name="code" :label="__('Supplier code')" :value="$supplier->code" required placeholder="SUP-001"/>
    <x-field name="name" :label="__('Name')" :value="$supplier->name" required/>
    <x-field name="type" type="select" :label="__('Type')" :value="$supplier->type" required :options="['distributor' => __('Distributor'), 'partner' => __('Partner'), 'master_dealer' => __('Master dealer'), 'local' => __('Local / ad hoc')]"/>
    <x-field name="npwp" :label="__('NPWP')" :value="$supplier->npwp"/>
    <x-field name="address" type="textarea" class="full" :label="__('Address')" :value="$supplier->address"/>
    <x-field name="pic_name" :label="__('PIC name')" :value="$supplier->pic_name"/>
    <x-field name="email" type="email" :label="__('Email')" :value="$supplier->email"/>
    <x-field name="phone" :label="__('Phone')" :value="$supplier->phone"/>
    <x-field name="payment_term_days" type="number" min="0" :label="__('Payment term (days)')" :value="$supplier->payment_term_days" required/>
    <x-field name="bank_name" :label="__('Bank')" :value="$supplier->bank_name"/>
    <x-field name="bank_account_no" :label="__('Account number')" :value="$supplier->bank_account_no"/>
    <x-field name="bank_account_name" :label="__('Account name')" :value="$supplier->bank_account_name"/>
    <x-field name="notes" type="textarea" class="full" :label="__('Notes')" :value="$supplier->notes"/>
    <div class="full"><x-check name="is_active" :label="__('Active')" :checked="$supplier->is_active"/></div>
  </div></div>
  <div class="actions"><button class="btn primary" type="submit">{{ __('Save') }}</button><a class="btn" href="{{ route('suppliers.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
