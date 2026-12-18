@extends('layouts.app')
@section('title', __('Supplier POs'))
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ __('Supplier POs') }}</h1><div class="sub">{{ __('POs to distributors and partners, for stock, for an order, or drop ship.') }}</div></div>
  <div class="actions"><a class="btn" href="{{ route('stock.incoming') }}">{{ __('Incoming / ETA') }}</a><a class="btn primary" href="{{ route('purchase-orders.create') }}">{{ __('New supplier PO') }}</a></div>
</div>
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('PO no., supplier, quote no.') }}" aria-label="{{ __('Search') }}">
    <select name="status" aria-label="{{ __('Status') }}">
      <option value="">{{ __('All statuses') }}</option>
      @foreach(['draft' => __('Draft'), 'pending_approval' => __('Waiting approval'), 'approved' => __('Approved'), 'sent' => __('Sent'), 'partial' => __('Partly received'), 'received' => __('Received'), 'cancelled' => __('Cancelled')] as $k => $v)
        <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>
      @endforeach
    </select>
    <button class="btn small">{{ __('Search') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('PO no.') }}</th><th>{{ __('Date') }}</th><th>{{ __('Supplier') }}</th><th>{{ __('Status') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Created by') }}</th></tr></thead>
    <tbody>
    @forelse($orders as $po)
      <tr>
        <td class="mono"><a href="{{ route('purchase-orders.show', $po) }}">{{ $po->number ?? __('Draft #:id', ['id' => $po->id]) }}</a> @if($po->is_drop_ship)<span class="badge">{{ __('Drop ship') }}</span>@endif</td>
        <td class="nowrap">{{ $po->date->format('d M Y') }}</td>
        <td>{{ $po->supplier->name }}<div class="muted small">{{ $po->supplier_quote_no }}</div></td>
        <td>@include('partials.po-status', ['status' => $po->status])</td>
        <td class="num">{{ idr($po->total) }}</td>
        <td class="small">{{ $po->creator?->name }}</td>
      </tr>
    @empty
      <tr><td colspan="6" class="empty">{{ __('No supplier POs yet.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $orders->links() }}
</div>
@endsection
