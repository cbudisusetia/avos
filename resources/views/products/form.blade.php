@extends('layouts.app')
@section('title', $product->exists ? $product->part_no : __('New product'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ $product->exists ? __('Edit product') : __('New product') }}</h1></div></div>
<form method="POST" action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}" class="stack">
  @csrf @if($product->exists) @method('PUT') @endif
  <div class="card"><div class="card-body form-grid">
    <x-field name="part_no" :label="__('Part no.')" :value="$product->part_no" required/>
    <x-field name="brand_id" type="select" :label="__('Brand')" :value="$product->brand_id" :options="$brands->pluck('name', 'id')"/>
    <x-field name="name" class="full" :label="__('Name')" :value="$product->name" required/>
    <x-field name="description" type="textarea" class="full" :label="__('Description (printed on documents)')" :value="$product->description"/>
    <div class="field @error('category_id') has-error @enderror">
      <label for="f_category_id">{{ __('Category') }}</label>
      <select id="f_category_id" name="category_id" data-category>
        <option value="">-</option>
        @foreach($categories as $c)
          <option value="{{ $c->id }}" data-group="{{ $c->item_group }}" data-serial="{{ (int) $c->serial_tracked_default }}" data-pph="{{ (int) $c->pph23_default }}" @selected(old('category_id', $product->category_id) == $c->id)>{{ $c->item_group === 'service' ? __('Service') : __('Product') }} · {{ $c->name }}</option>
        @endforeach
      </select>
      <div class="hint">{{ __('Services carry PPh 23 and are reported separately.') }}</div>
    </div>
    <x-field name="uom" :label="__('Unit of measure')" :value="$product->uom" required list="uoms"/>
    <datalist id="uoms"><option value="Unit"><option value="Lot"><option value="Set"><option value="Meter"><option value="12 Months"><option value="36 Months"></datalist>
    <x-field name="warranty_months" type="number" min="0" :label="__('Warranty (months)')" :value="$product->warranty_months"/>
    <x-field name="subscription_months" type="number" min="1" :label="__('Subscription / licence (months)')" :value="$product->subscription_months"/>
    <x-field name="coretax_code" :label="__('Coretax goods/service code')" :value="$product->coretax_code" inputmode="numeric" maxlength="6" :hint="__('6 digits, for the faktur export.')"/>
    <x-field name="list_price" type="number" step="0.01" min="0" :label="__('List price (IDR)')" :value="$product->list_price"/>
    <x-field name="manual_cost" type="number" step="0.01" min="0" :label="__('Manual cost (IDR)')" :value="$product->manual_cost" :hint="__('Used until there are purchase prices from supplier POs.')"/>
    <x-field name="notes" type="textarea" class="full" :label="__('Notes (internal)')" :value="$product->notes"/>
    <div class="field full checks">
      <x-check name="is_serial_tracked" :label="__('Serial-number tracked')" :checked="$product->is_serial_tracked"/>
      <x-check name="pph23_applicable" :label="__('PPh 23 applies')" :checked="$product->pph23_applicable"/>
      <x-check name="needs_review" :label="__('Needs checking')" :checked="$product->needs_review"/>
      <x-check name="is_active" :label="__('Active')" :checked="$product->is_active"/>
    </div>
  </div></div>
  <div class="actions"><button class="btn primary" type="submit">{{ __('Save') }}</button><a class="btn" href="{{ $product->exists ? route('products.show', $product) : route('products.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
