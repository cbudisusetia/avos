@extends('layouts.app')
@section('title', $po->exists ? ($po->number ?? __('Draft PO')) : __('New supplier PO'))
@section('content')
@php
  $lines = old('lines', $po->exists ? $po->lines->map(fn ($l) => [
      'part_no' => $l->product->part_no, 'brand' => $l->product->brand?->name, 'description' => $l->description,
      'qty' => +$l->qty, 'uom' => $l->uom, 'unit_cost' => +$l->unit_cost, 'availability' => $l->availability, 'eta' => $l->eta?->toDateString(),
  ])->all() : [['availability' => 'ready', 'qty' => 1, 'uom' => 'Unit']]);
  $catalog = $products->mapWithKeys(fn ($p) => [$p->part_no => ['name' => $p->name, 'uom' => $p->uom, 'brand' => $p->brand?->name]]);
  $shipTo = $po->ship_to ?? [];
@endphp
<div class="page-head"><div class="grow"><h1>{{ $po->exists ? __('Edit supplier PO') : __('New supplier PO') }}</h1>
<div class="sub">{{ __('Above :amount the PO needs superuser approval before it gets a number.', ['amount' => idr(\App\Models\Setting::get('supplier_po_approval_threshold'))]) }}</div></div></div>

<form method="POST" action="{{ $po->exists ? route('purchase-orders.update', $po) : route('purchase-orders.store') }}" class="stack" data-po-form data-ppn="{{ \App\Models\Setting::get('ppn_rate', 11) }}">
  @csrf @if($po->exists) @method('PUT') @endif
  <div class="card"><div class="card-body form-grid">
    <x-field name="supplier_id" type="select" :label="__('Supplier')" :value="$po->supplier_id" required :options="$suppliers->pluck('name', 'id')"/>
    <x-field name="supplier_quote_no" :label="__('Supplier quote no.')" :value="$po->supplier_quote_no"/>
    <x-field name="date" type="date" :label="__('PO date')" :value="$po->date?->toDateString() ?? $po->date" required/>
    <x-field name="payment_term_days" type="number" min="0" :label="__('Payment term (days)')" :value="$po->payment_term_days ?? $suppliers->firstWhere('id', $po->supplier_id)?->payment_term_days ?? 30" required/>
    <x-field name="payment_terms_text" :label="__('Payment terms (printed)')" :value="$po->payment_terms_text" placeholder="30 days after invoice"/>
    <x-field name="dp_amount" type="number" step="0.01" min="0" :label="__('DP to supplier (IDR)')" :value="$po->dp_amount ? +$po->dp_amount : null"/>
    <x-field name="project_id" type="select" :label="__('For project (optional)')" :value="$po->project_id" :options="$projects->mapWithKeys(fn ($p) => [$p->id => $p->code.' · '.$p->name])" :hint="__('Received goods are then reserved for this project.')"/>
    <x-field name="warehouse_id" type="select" :label="__('Deliver to warehouse')" :value="$po->warehouse_id" :options="$warehouses->pluck('name', 'id')"/>
    <div class="field full"><x-check name="is_drop_ship" :label="__('Drop ship: supplier delivers straight to the customer')" :checked="$po->is_drop_ship" data-toggle-target="#dropship"/></div>
    <div id="dropship" class="full form-grid" style="grid-column:1/-1" @unless(old('is_drop_ship', $po->is_drop_ship)) hidden @endunless>
      <x-field name="ship_to_name" :label="__('Ship to (company)')" :value="$shipTo['name'] ?? null"/>
      <x-field name="ship_to_pic" :label="__('Ship to PIC / phone')" :value="$shipTo['pic'] ?? null"/>
      <x-field name="ship_to_address" type="textarea" class="full" :label="__('Ship to address')" :value="$shipTo['address'] ?? null"/>
    </div>
    <x-field name="notes" type="textarea" class="full" :label="__('Notes')" :value="$po->notes"/>
  </div></div>

  <div class="card">
    <div class="card-head"><h2 class="grow">{{ __('Lines') }}</h2><span class="muted small">{{ __('Unknown part numbers create a new product marked "to check".') }}</span></div>
    <div class="table-wrap"><table class="table lines-table">
      <thead><tr><th style="width:44px"></th><th style="min-width:170px">{{ __('Part no.') }}</th><th style="min-width:110px">{{ __('Brand') }}</th><th style="min-width:220px">{{ __('Description') }}</th><th style="width:90px">{{ __('Qty') }}</th><th style="width:90px">{{ __('UOM') }}</th><th style="min-width:140px">{{ __('Unit cost') }}</th><th style="min-width:120px">{{ __('Availability') }}</th><th style="min-width:150px">ETA</th><th class="num">{{ __('Total') }}</th></tr></thead>
      <tbody data-lines>
      @foreach($lines as $i => $line)
        @include('purchase-orders.line-row', ['i' => $i, 'line' => $line])
      @endforeach
      </tbody>
    </table></div>
    <template data-line-template>@include('purchase-orders.line-row', ['i' => '__I__', 'line' => ['availability' => 'ready', 'qty' => 1, 'uom' => 'Unit']])</template>
    <div class="card-body" style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap">
      <button type="button" class="btn small" data-add-line>+ {{ __('Add line') }}</button>
      <div class="grow"></div>
      <dl class="props" style="grid-template-columns:120px 160px">
        <dt>{{ __('Subtotal') }}</dt><dd class="right" data-subtotal>-</dd>
        <dt>PPN</dt><dd class="right" data-ppn-amount>-</dd>
        <dt><strong>{{ __('Total') }}</strong></dt><dd class="right"><strong data-total>-</strong></dd>
      </dl>
    </div>
  </div>
  <datalist id="product-parts">@foreach($products as $p)<option value="{{ $p->part_no }}">{{ $p->name }}</option>@endforeach</datalist>
  <script type="application/json" id="product-catalog">@json($catalog)</script>
  @error('lines')<div class="alert error">{{ $message }}</div>@enderror
  <div class="actions">
    <button class="btn" type="submit" name="action" value="save">{{ __('Save draft') }}</button>
    <button class="btn primary" type="submit" name="action" value="submit">{{ __('Save and submit') }}</button>
    <a class="btn" href="{{ $po->exists ? route('purchase-orders.show', $po) : route('purchase-orders.index') }}">{{ __('Cancel') }}</a>
  </div>
</form>
@endsection
