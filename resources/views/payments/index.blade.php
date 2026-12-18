@extends('layouts.app')
@section('title', __('Customer payments'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Customer payments') }}</h1><div class="sub">{{ __('One transfer can pay several invoices.') }}</div></div>
  <div class="actions"><a class="btn primary" href="{{ route('payments.create') }}">{{ __('Record payment') }}</a></div></div>
<div class="card"><div class="table-wrap"><table class="table">
  <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Reference') }}</th><th>{{ __('Invoices') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
  <tbody>
  @forelse($payments as $p)
    <tr><td class="nowrap">{{ $p->date->format('d M Y') }}</td><td>{{ $p->customer->name }}</td><td class="small">{{ $p->bank_account }} {{ $p->reference }}</td>
      <td class="small">@foreach($p->allocations as $a)<div><a class="mono" href="{{ route('invoices.show', $a->invoice) }}">{{ $a->invoice->number }}</a> {{ idr($a->amount) }}</div>@endforeach</td>
      <td class="num">{{ idr($p->amount) }}</td></tr>
  @empty
    <tr><td colspan="5" class="empty">{{ __('No payments yet.') }}</td></tr>
  @endforelse
  </tbody>
</table></div>{{ $payments->links() }}</div>
@endsection
