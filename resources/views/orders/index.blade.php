@extends('layouts.app')
@section('title', __('Customer orders'))
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ __('Customer orders') }}</h1><div class="sub">{{ __('Customer POs. A project order also creates a project code.') }}</div></div>
  <div class="actions"><a class="btn" href="{{ route('export', 'orders') }}">Excel</a><a class="btn primary" href="{{ route('orders.create') }}">{{ __('New customer PO') }}</a></div>
</div>
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('PO no., customer, project code') }}" aria-label="{{ __('Search') }}">
    <select name="kind" aria-label="{{ __('Kind') }}"><option value="">{{ __('All kinds') }}</option><option value="simple" @selected(request('kind') === 'simple')>{{ __('Simple order') }}</option><option value="project" @selected(request('kind') === 'project')>{{ __('Project') }}</option></select>
    <button class="btn small">{{ __('Search') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Customer PO') }}</th><th>{{ __('Date') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Kind') }}</th><th>{{ __('Status') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Sales') }}</th></tr></thead>
    <tbody>
    @forelse($orders as $o)
      <tr>
        <td class="mono"><a href="{{ route('orders.show', $o) }}">{{ $o->customer_po_no }}</a></td>
        <td class="nowrap">{{ $o->customer_po_date->format('d M Y') }}</td>
        <td>{{ $o->customer->name }}@if($o->endUser)<div class="muted small">{{ __('End user') }}: {{ $o->endUser->name }}</div>@endif</td>
        <td>@if($o->project)<span class="badge blue mono">{{ $o->project->code }}</span>@else<span class="badge">{{ __('Simple order') }}</span>@endif</td>
        <td>@include('partials.doc-status', ['status' => $o->status])</td>
        <td class="num">{{ idr($o->total) }}</td>
        <td class="small">{{ $o->sales?->name }}</td>
      </tr>
    @empty
      <tr><td colspan="7" class="empty">{{ __('No customer POs yet.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $orders->links() }}
</div>
@endsection
