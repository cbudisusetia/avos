@extends('layouts.app')
@section('title', __('Record payment'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Record payment') }}</h1><div class="sub">{{ __('Enter the transfer, then split it over the open invoices.') }}</div></div></div>
<form method="GET" class="card" style="margin-bottom:16px"><div class="card-body filters">
  <select name="customer" aria-label="{{ __('Customer') }}" data-autosubmit><option value="">{{ __('Choose customer with open invoices') }}</option>@foreach($customers as $c)<option value="{{ $c->id }}" @selected($customer?->id === $c->id)>{{ $c->name }}</option>@endforeach</select>
  <noscript><button class="btn small">{{ __('Show') }}</button></noscript>
</div></form>
@if($customer)
<form method="POST" action="{{ route('payments.store') }}" class="stack">@csrf
  <input type="hidden" name="customer_id" value="{{ $customer->id }}">
  <div class="card"><div class="card-body form-grid">
    <x-field name="date" type="date" :label="__('Payment date')" :value="now()->toDateString()" required/>
    <x-field name="amount" type="number" step="any" :label="__('Amount received')" required/>
    <x-field name="bank_account" :label="__('Into bank account')" :value="\App\Models\Setting::get('bank_name')"/>
    <x-field name="reference" :label="__('Reference')"/>
    <x-field name="notes" type="textarea" class="full" :label="__('Notes')"/>
  </div></div>
  <div class="card"><div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Invoice') }}</th><th>{{ __('Due') }}</th><th class="num">{{ __('Balance') }}</th><th style="width:170px">{{ __('Pay') }}</th><th style="width:140px">{{ __('Write-off') }}</th><th>{{ __('Note') }}</th></tr></thead>
    <tbody>
    @forelse($open as $inv)
      <tr><td class="mono"><a href="{{ route('invoices.show', $inv) }}">{{ $inv->number }}</a></td><td class="nowrap">{{ $inv->due_date->format('d M Y') }}</td><td class="num">{{ idr($inv->balance()) }}</td>
        <td><input type="number" step="any" min="0" name="allocations[{{ $inv->id }}][amount]" value="{{ old("allocations.{$inv->id}.amount") }}" placeholder="{{ +$inv->balance() }}" aria-label="{{ __('Pay') }}"></td>
        <td><input type="number" step="any" min="0" name="allocations[{{ $inv->id }}][write_off]" value="{{ old("allocations.{$inv->id}.write_off") }}" aria-label="{{ __('Write-off') }}"></td>
        <td><input type="text" name="allocations[{{ $inv->id }}][note]" value="{{ old("allocations.{$inv->id}.note") }}" aria-label="{{ __('Note') }}"></td></tr>
      @error("allocations.{$inv->id}.amount")<tr><td colspan="6" style="color:var(--red)">{{ $message }}</td></tr>@enderror
    @empty
      <tr><td colspan="6" class="empty">{{ __('No open invoices.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div></div>
  @error('allocations')<div class="alert error">{{ $message }}</div>@enderror
  <div class="actions"><button class="btn primary">{{ __('Save payment') }}</button></div>
</form>
@endif
@endsection
