@extends('layouts.app')
@section('title', $project->code)
@section('content')
@php
  $u = auth()->user();
  $statuses = ['active' => __('Active'), 'implementation' => __('Implementation'), 'bast_signed' => __('BAST signed'), 'closed' => __('Closed'), 'cancelled' => __('Cancelled')];
  $canEdit = $u->isSuperuser() || $u->hasRole('operations') || $project->accountManagers->contains($u);
  $orderTotal = $project->salesOrders->sum('total');
@endphp
<div class="page-head">
  <div class="grow">
    <h1><span class="mono">{{ $project->code }}</span> · {{ $project->name }}</h1>
    <div class="sub">{{ $project->customer->name }} @if($project->site) · {{ $project->site->name }} @endif · PM: {{ $project->pm?->name ?? __('not set') }} · {{ __('AM') }}: {{ $project->accountManagers->pluck('name')->join(', ') ?: '-' }}</div>
  </div>
  <div class="actions"><span class="badge blue">{{ $statuses[$project->status] ?? $project->status }}</span>
    @if($u->isSuperuser() || $project->pm_user_id === $u->id)<a class="btn primary" href="{{ route('bast.create', $project) }}">{{ __('New BAST') }}</a>@endif</div>
</div>

<div class="grid grid-4" style="margin-bottom:16px">
  <div class="card stat"><div class="label">{{ __('Customer POs') }}</div><div class="value">{{ $project->salesOrders->count() }}</div></div>
  <div class="card stat"><div class="label">{{ __('Order value incl. PPN') }}</div><div class="value" style="font-size:20px">{{ idr($orderTotal) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Reserved stock units') }}</div><div class="value">{{ $reserved->count() }}</div></div>
  <div class="card stat"><div class="label">{{ __('Delivered units') }}</div><div class="value">{{ $project->stockUnits->where('status', 'delivered')->count() }}</div></div>
</div>

<div class="grid grid-2">
  <div class="card"><div class="card-head"><h2>{{ __('Customer POs') }}</h2></div><div class="card-body">
    @foreach($project->salesOrders as $o)<div><a class="mono" href="{{ route('orders.show', $o) }}">{{ $o->customer_po_no }}</a> · {{ $o->customer_po_date->format('d M Y') }} · {{ idr($o->total) }} @include('partials.doc-status', ['status' => $o->status])</div>@endforeach
  </div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Supplier POs for this project') }}</h2></div><div class="card-body">
    @forelse($project->purchaseOrders as $po)<div>@can('purchasing.manage')<a class="mono" href="{{ route('purchase-orders.show', $po) }}">{{ $po->number ?? '#'.$po->id }}</a>@else<span class="mono">{{ $po->number ?? '#'.$po->id }}</span>@endcan · {{ $po->supplier->name }} @include('partials.po-status', ['status' => $po->status])</div>@empty<span class="muted">-</span>@endforelse
  </div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Reserved stock') }}</h2></div><div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Serial no.') }}</th><th>{{ __('Received') }}</th></tr></thead>
    <tbody>@forelse($reserved as $s)<tr><td class="mono">{{ $s->product->part_no }}</td><td class="mono">{{ $s->serial_no ?? '-' }}</td><td class="small">{{ $s->received_date?->format('d M Y') }}</td></tr>@empty<tr><td colspan="3" class="empty">{{ __('Nothing reserved.') }}</td></tr>@endforelse</tbody>
  </table></div></div>
  <div class="card"><div class="card-head"><h2>{{ __('DO, invoices and BAST') }}</h2></div><div class="card-body">
    @foreach($project->deliveryOrders as $d)<div>DO @if($u->canDo('delivery.manage'))<a class="mono" href="{{ route('delivery.show', $d) }}">{{ $d->number ?? '#'.$d->id }}</a>@else<span class="mono">{{ $d->number }}</span>@endif @include('partials.doc-status', ['status' => $d->status])</div>@endforeach
    @foreach($project->invoices as $inv)<div>{{ $inv->type === 'proforma' ? 'PI' : 'INV' }} @if($u->canDo('invoices.manage'))<a class="mono" href="{{ route('invoices.show', $inv) }}">{{ $inv->number }}</a>@else<span class="mono">{{ $inv->number }}</span>@endif · {{ idr($inv->total) }} @include('partials.doc-status', ['status' => $inv->status])</div>@endforeach
    @foreach($project->basts as $b)<div>BAST <a class="mono" href="{{ route('bast.show', $b) }}">{{ $b->number }}</a> @include('partials.doc-status', ['status' => $b->status])</div>@endforeach
    @if($project->deliveryOrders->isEmpty() && $project->invoices->isEmpty() && $project->basts->isEmpty())<span class="muted">{{ __('Nothing issued yet.') }}</span>@endif
  </div></div>
</div>

@if($canEdit)
<form method="POST" action="{{ route('projects.update', $project) }}" class="card" style="margin-top:16px">@csrf @method('PUT')
  <div class="card-head"><h2>{{ __('Project details') }}</h2></div>
  <div class="card-body form-grid">
    <x-field name="name" :label="__('Name')" :value="$project->name" required/>
    <x-field name="pm_user_id" type="select" :label="__('Project manager')" :value="$project->pm_user_id" :options="$pms->pluck('name', 'id')"/>
    <x-field name="status" type="select" :label="__('Status')" :value="$project->status" :options="$statuses" required/>
    <x-field name="type_of_work" :label="__('Type of work')" :value="$project->type_of_work"/>
    <x-field name="est_start_date" type="date" :label="__('Est. start')" :value="$project->est_start_date?->toDateString()"/>
    <x-field name="est_do_date" type="date" :label="__('Est. DO')" :value="$project->est_do_date?->toDateString()"/>
    <x-field name="est_bast_date" type="date" :label="__('Est. BAST')" :value="$project->est_bast_date?->toDateString()"/>
    <x-field name="est_final_payment_date" type="date" :label="__('Est. final payment')" :value="$project->est_final_payment_date?->toDateString()"/>
    <x-field name="notes" type="textarea" class="full" :label="__('Notes')" :value="$project->notes"/>
  </div>
  <div class="card-body actions"><button class="btn primary">{{ __('Save') }}</button></div>
</form>
@endif
@endsection
