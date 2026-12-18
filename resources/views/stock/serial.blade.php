@extends('layouts.app')
@section('title', __('Serial search'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Serial search') }}</h1><div class="sub">{{ __('The whole story of a unit: supplier PO, receipt, project or customer, warranty.') }}</div></div></div>
<form method="GET" class="filters" style="margin-bottom:16px"><input type="search" name="q" value="{{ $q }}" placeholder="{{ __('Serial number') }}" aria-label="{{ __('Serial number') }}" autofocus><button class="btn primary small">{{ __('Search') }}</button></form>
@if($q !== '' && $units->isEmpty())<div class="card"><div class="empty">{{ __('No unit found with that serial number.') }}</div></div>@endif
<div class="stack">
@foreach($units as $u)
  <div class="card">
    <div class="card-head"><div class="grow"><strong class="mono">{{ $u->serial_no }}</strong> · <span class="mono">{{ $u->product->part_no }}</span> {{ $u->product->name }}</div>@include('partials.unit-status', ['status' => $u->status])</div>
    <div class="card-body"><dl class="props">
      <dt>{{ __('Supplier PO') }}</dt><dd class="mono">{{ $u->poLine?->purchaseOrder?->number ?? '-' }} <span class="muted">{{ $u->supplier?->name }}</span></dd>
      <dt>{{ __('Received') }}</dt><dd>{{ $u->received_date?->format('d M Y') ?? '-' }}</dd>
      @if($canCost)<dt>{{ __('Unit cost') }}</dt><dd>{{ idr($u->unit_cost) }}</dd>@endif
      <dt>{{ __('Reserved for') }}</dt><dd>{{ $u->reservedProject?->code ?? '-' }}</dd>
      <dt>{{ __('Delivered') }}</dt><dd>{{ $u->deliveryLine?->deliveryOrder?->number ?? '-' }} {{ $u->delivered_date?->format('d M Y') }} {{ $u->customer?->name }} {{ $u->project?->code }}</dd>
      <dt>{{ __('Warranty') }}</dt><dd>{{ $u->warranty_start?->format('d M Y') ?? '-' }} → {{ $u->warranty_end?->format('d M Y') ?? '-' }}</dd>
    </dl>
    <h3 style="margin-top:14px">{{ __('History') }}</h3>
    @foreach($u->movements as $m)
      <div class="small">{{ $m->created_at->format('d M Y H:i') }} · <span class="badge">{{ $m->type }}</span> {{ $m->note }} <span class="muted">{{ $m->user?->name }}</span></div>
    @endforeach
    </div>
  </div>
@endforeach
</div>
@endsection
