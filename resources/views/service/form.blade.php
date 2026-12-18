@extends('layouts.app')
@section('title', __('New contract'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('New service contract') }}</h1><div class="sub">{{ __('Visits are scheduled evenly over the period. Dates can be changed later.') }}</div></div></div>
<form method="POST" action="{{ route('service.store') }}" class="stack" style="max-width:900px">@csrf
  <div class="card"><div class="card-body form-grid">
    <x-field name="customer_id" type="select" :label="__('Customer')" :value="$contract->customer_id" required :options="$customers"/>
    <x-field name="project_id" type="select" :label="__('Project')" :value="$contract->project_id" :options="$projects"/>
    <x-field name="name" :label="__('Name')" class="full" placeholder="Maintenance 2027 · Ruang rapat lt. 12" required/>
    <x-field name="start_date" type="date" :label="__('Start')" :value="$contract->start_date->toDateString()" required/>
    <x-field name="end_date" type="date" :label="__('End')" :value="$contract->end_date->toDateString()" required/>
    <x-field name="visits_per_year" type="number" :label="__('Preventive visits per year')" :value="$contract->visits_per_year" required/>
    <x-field name="sales_user_id" type="select" :label="__('Sales')" :options="$salesUsers"/>
    <x-field name="notes" type="textarea" class="full" :label="__('Notes')"/>
  </div></div>
  <div class="actions"><button class="btn primary">{{ __('Save') }}</button><a class="btn" href="{{ route('service.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
