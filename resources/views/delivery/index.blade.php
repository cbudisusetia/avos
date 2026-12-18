@extends('layouts.app')
@section('title', __('Delivery orders'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Delivery orders') }}</h1><div class="sub">{{ __('A DO can be issued whenever stock is available, or as drop ship from the distributor.') }}</div></div></div>
@if($ready->isNotEmpty())
<div class="card" style="margin-bottom:16px"><div class="card-head"><h2>{{ __('Waiting for delivery') }}</h2></div><div class="table-wrap"><table class="table">
  <tbody>@foreach($ready as $o)<tr><td class="mono">{{ $o->customer_po_no }}</td><td>{{ $o->customer->name }}</td><td>@include('partials.doc-status', ['status' => $o->status])</td><td class="right"><a class="btn small primary" href="{{ route('delivery.create', ['order' => $o->id]) }}">{{ __('Make DO') }}</a></td></tr>@endforeach</tbody>
</table></div></div>
@endif
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('DO no., customer, PO no.') }}" aria-label="{{ __('Search') }}">
    <select name="status" aria-label="{{ __('Status') }}"><option value="">{{ __('All statuses') }}</option>@foreach(['pending_approval' => __('Waiting approval'), 'issued' => __('Issued'), 'signed' => __('Signed'), 'cancelled' => __('Cancelled')] as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select>
    <button class="btn small">{{ __('Search') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Customer PO') }}</th><th>{{ __('Method') }}</th><th>{{ __('Status') }}</th></tr></thead>
    <tbody>
    @forelse($dos as $d)
      <tr>
        <td class="mono"><a href="{{ route('delivery.show', $d) }}">{{ $d->number ?? __('Draft #:id', ['id' => $d->id]) }}</a></td>
        <td class="nowrap">{{ $d->date->format('d M Y') }}</td>
        <td>{{ $d->customer->name }}</td>
        <td class="mono small">{{ $d->salesOrder?->customer_po_no }} @if($d->project)<span class="badge blue">{{ $d->project->code }}</span>@endif</td>
        <td>@if($d->is_drop_ship)<span class="badge amber">{{ __('Drop ship') }}</span>@else{{ __(ucfirst($d->method)) }}@endif</td>
        <td>@include('partials.doc-status', ['status' => $d->status])</td>
      </tr>
    @empty
      <tr><td colspan="6" class="empty">{{ __('No delivery orders yet.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $dos->links() }}
</div>
@endsection
