@extends('layouts.app')
@section('title', __('New loan'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('New demo loan') }}</h1><div class="sub">{{ __('Gets a GEN-AVT number and a loan form to sign.') }}</div></div></div>
<form method="POST" action="{{ route('demo.store') }}" class="stack" style="max-width:1000px">@csrf
  <div class="card"><div class="card-body form-grid">
    <x-field name="customer_id" type="select" :label="__('Customer (if any)')" :value="$loan->customer_id" :options="$customers"/>
    <x-field name="borrower_company" :label="__('Company')" :hint="__('Filled from the customer when empty.')"/>
    <x-field name="borrower_name" :label="__('Borrower name')" required/>
    <x-field name="borrower_phone" :label="__('Phone')"/>
    <x-field name="location" type="textarea" class="full" :label="__('Location of the units')"/>
    <x-field name="sales_user_id" type="select" :label="__('Sales')" :value="$loan->sales_user_id" :options="$salesUsers"/>
    <x-field name="loan_date" type="date" :label="__('Loan date')" :value="$loan->loan_date->toDateString()" required/>
    <x-field name="planned_return_date" type="date" :label="__('Return by')" :value="$loan->planned_return_date->toDateString()" required/>
    <x-field name="purpose" type="textarea" class="full" :label="__('Purpose')" placeholder="POC ruang rapat, pameran, trial..."/>
    <x-field name="notes" type="textarea" class="full" :label="__('Notes')"/>
  </div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Units') }}</h2><span class="muted small">{{ __('Demo units first, then free single units from stock.') }}</span></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th></th><th>{{ __('Part no.') }}</th><th>{{ __('Name') }}</th><th>{{ __('Serial no.') }}</th><th>{{ __('Type') }}</th><th>{{ __('Accessories') }}</th></tr></thead>
      <tbody>
      @forelse($units as $u)
        <tr>
          <td><input type="checkbox" name="units[]" value="{{ $u->id }}" @checked(in_array($u->id, old('units', $selected)))></td>
          <td class="mono">{{ $u->product->part_no }}</td><td>{{ $u->product->name }}</td><td class="mono">{{ $u->serial_no ?? '-' }}</td>
          <td>@if($u->is_demo)<span class="badge amber">{{ __('Demo') }}</span>@else<span class="badge">{{ __('Stock') }}</span>@endif</td>
          <td><input type="text" name="accessories[{{ $u->id }}]" value="{{ old('accessories.'.$u->id) }}" placeholder="{{ __('Remote, cable, adaptor...') }}" aria-label="{{ __('Accessories') }}"></td>
        </tr>
      @empty
        <tr><td colspan="6" class="empty">{{ __('No free units to lend.') }}</td></tr>
      @endforelse
      </tbody>
    </table></div>
  </div>
  <div class="actions"><button class="btn primary">{{ __('Save loan') }}</button><a class="btn" href="{{ route('demo.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
