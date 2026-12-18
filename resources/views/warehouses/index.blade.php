@extends('layouts.app')
@section('title', __('Warehouses'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Warehouses') }}</h1><div class="sub">{{ __('One warehouse for now. A second one can be added later without changes.') }}</div></div></div>
<div class="stack" style="max-width:820px">
@foreach($warehouses as $w)
  <div class="card"><div class="card-body">
    <form method="POST" action="{{ route('warehouses.update', $w) }}" class="form-grid">@csrf @method('PUT')
      <x-field name="code" :label="__('Code')" :value="$w->code" required/>
      <x-field name="name" :label="__('Name')" :value="$w->name" required/>
      <x-field name="address" type="textarea" class="full" :label="__('Address')" :value="$w->address"/>
      <x-field name="pic_name" :label="__('PIC')" :value="$w->pic_name"/>
      <div class="field" style="align-self:end"><x-check name="is_active" :label="__('Active')" :checked="$w->is_active"/></div>
      <div class="full"><button class="btn small primary">{{ __('Save') }}</button></div>
    </form>
  </div></div>
@endforeach
  <details class="panel"><summary>{{ __('Add warehouse') }}</summary>
    <form method="POST" action="{{ route('warehouses.store') }}" class="form-grid">@csrf
      <x-field name="code" :label="__('Code')" required/>
      <x-field name="name" :label="__('Name')" required/>
      <x-field name="address" type="textarea" class="full" :label="__('Address')"/>
      <x-field name="pic_name" :label="__('PIC')"/>
      <div class="full"><button class="btn small primary">{{ __('Add') }}</button></div>
    </form>
  </details>
</div>
@endsection
