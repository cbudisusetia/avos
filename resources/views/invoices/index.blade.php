@extends('layouts.app')
@section('title', __('Invoices'))
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ __('Invoices') }}</h1><div class="sub">{{ __('Proforma (PI) and invoices (INV). Outstanding: :amt', ['amt' => idr($outstanding ?? 0)]) }}</div></div>
  <div class="actions"><a class="btn" href="{{ route('export', 'receivables') }}">Excel</a>@can('payments.manage')<a class="btn primary" href="{{ route('payments.create') }}">{{ __('Record payment') }}</a>@endcan</div>
</div>
@if($toInvoice->isNotEmpty())
<div class="card" style="margin-bottom:16px"><div class="card-head"><h2>{{ __('Delivered, not yet invoiced') }}</h2></div><div class="table-wrap"><table class="table">
  <tbody>@foreach($toInvoice as $o)<tr><td class="mono"><a href="{{ route('orders.show', $o) }}">{{ $o->customer_po_no }}</a></td><td>{{ $o->customer->name }}</td><td>@include('partials.doc-status', ['status' => $o->status])</td><td class="num">{{ idr($o->total) }}</td></tr>@endforeach</tbody>
</table></div></div>
@endif
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Number, customer, PO no.') }}" aria-label="{{ __('Search') }}">
    <select name="type" aria-label="{{ __('Type') }}"><option value="">{{ __('PI and invoices') }}</option><option value="proforma" @selected(request('type') === 'proforma')>PI</option><option value="invoice" @selected(request('type') === 'invoice')>{{ __('Invoice') }}</option></select>
    <select name="status" aria-label="{{ __('Status') }}"><option value="">{{ __('All statuses') }}</option><option value="open" @selected(request('status') === 'open')>{{ __('Unpaid') }}</option><option value="overdue" @selected(request('status') === 'overdue')>{{ __('Overdue') }}</option><option value="paid" @selected(request('status') === 'paid')>{{ __('Paid') }}</option></select>
    <button class="btn small">{{ __('Search') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Customer PO') }}</th><th>{{ __('Due') }}</th><th>{{ __('Status') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Balance') }}</th></tr></thead>
    <tbody>
    @forelse($invoices as $inv)
      <tr>
        <td class="mono"><a href="{{ route('invoices.show', $inv) }}">{{ $inv->number }}</a>@if($inv->kind === 'down_payment') <span class="badge">DP</span>@endif</td>
        <td class="nowrap">{{ $inv->date->format('d M Y') }}</td>
        <td>{{ $inv->customer->name }}</td>
        <td class="mono small">{{ $inv->salesOrder?->customer_po_no }}</td>
        <td class="nowrap {{ $inv->isOverdue() ? 'text-red' : '' }}" @if($inv->isOverdue()) style="color:var(--red)" @endif>{{ $inv->due_date->format('d M Y') }}</td>
        <td>@include('partials.doc-status', ['status' => $inv->isOverdue() ? 'overdue' : $inv->status])</td>
        <td class="num">{{ idr($inv->total) }}</td>
        <td class="num">{{ in_array($inv->status, ['cancelled', 'converted']) ? '-' : idr($inv->balance()) }}</td>
      </tr>
    @empty
      <tr><td colspan="8" class="empty">{{ __('No invoices yet.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $invoices->links() }}
</div>
@endsection
