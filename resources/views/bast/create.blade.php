@extends('layouts.app')
@section('title', __('New BAST'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('New BAST') }}</h1><div class="sub"><span class="mono">{{ $project->code }}</span> · {{ $project->name }} · {{ $project->customer->name }}</div></div></div>
<form method="POST" action="{{ route('bast.store', $project) }}" class="stack">@csrf
  <div class="card"><div class="card-body form-grid">
    <x-field name="date" type="date" :label="__('Date')" :value="now()->toDateString()" required/>
    <x-field name="sales_order_id" type="select" :label="__('Customer PO')" :options="$project->salesOrders->pluck('customer_po_no', 'id')"/>
    <x-field name="site" :label="__('Site')" :value="$project->site?->name"/>
    <x-field name="type_of_work" :label="__('Type of work')" :value="$project->type_of_work"/>
    <x-field name="customer_signer_name" :label="__('Customer signer name')"/>
    <x-field name="customer_signer_title" :label="__('Customer signer title')"/>
    <x-field name="scope" type="textarea" class="full" :label="__('Scope of work (one item per line)')" rows="6" :value="$project->salesOrders->flatMap->lines->pluck('description')->join(PHP_EOL)"/>
    <x-field name="notes" type="textarea" class="full" :label="__('Notes')"/>
  </div></div>
  <div class="actions"><button class="btn primary">{{ __('Issue BAST') }}</button><a class="btn" href="{{ route('projects.show', $project) }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
