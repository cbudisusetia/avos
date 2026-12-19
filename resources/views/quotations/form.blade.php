@extends('layouts.app')
@section('title', $q->exists ? $q->displayNumber() : __('New quotation'))
@section('content')
@php
  $lines = old('lines', $q->exists ? $q->lines->map(fn ($l) => $l->only(['item_group', 'part_no', 'brand', 'description', 'uom', 'availability']) + ['qty' => +$l->qty, 'unit_price' => +$l->unit_price, 'discount_amount' => +$l->discount_amount ?: '', 'unit_cost' => $l->unit_cost !== null ? +$l->unit_cost : ''])->all() : [['item_group' => 'product', 'qty' => 1, 'uom' => 'Unit']]);
  $catalog = $products->mapWithKeys(fn ($p) => [$p->part_no => ['name' => $p->name, 'uom' => $p->uom, 'brand' => $p->brand?->name, 'group' => $p->item_group, 'price' => $p->list_price ? +$p->list_price : null, 'cost' => $p->costStats(), 'stock' => $p->item_group === 'product' ? $p->stockSummary() : null]]);
@endphp
<div class="page-head"><div class="grow"><h1>{{ $q->exists ? __('Edit quotation') : __('New quotation') }} @if($q->revision)<span class="badge">Rev.{{ $q->revision }}</span>@endif</h1></div></div>
<form method="POST" action="{{ $q->exists ? route('quotations.update', $q) : route('quotations.store') }}" class="stack" data-po-form data-ppn="{{ \App\Models\Setting::get('ppn_rate', 11) }}" data-min-margin="{{ \App\Models\Setting::get('min_margin_pct', 10) }}">
  @csrf @if($q->exists) @method('PUT') @endif
  <div class="card"><div class="card-body form-grid">
    <x-field name="customer_id" type="select" :label="__('Customer')" :value="$q->customer_id" required :options="$customers->pluck('name', 'id')"/>
    <x-field name="site_id" type="select" :label="__('Site')" :value="$q->site_id" :options="$customers->flatMap(fn ($c) => $c->sites->mapWithKeys(fn ($s) => [$s->id => $c->code.' · '.$s->name]))"/>
    <x-field name="attention" :label="__('Attention (PIC)')" :value="$q->attention"/>
    <x-field name="subject" :label="__('Subject')" :value="$q->subject" placeholder="Meeting room video conferencing"/>
    <x-field name="date" type="date" :label="__('Date')" :value="$q->date?->toDateString() ?? $q->date" required/>
    <x-field name="valid_until" type="date" :label="__('Valid until')" :value="$q->valid_until?->toDateString() ?? $q->valid_until"/>
    @if(auth()->user()->isSuperuser())<x-field name="sales_user_id" type="select" :label="__('Sales')" :value="$q->sales_user_id" :options="$salesUsers->pluck('name', 'id')"/>@endif
  </div></div>

  <div class="card">
    <div class="card-head"><h2 class="grow">{{ __('Lines') }}</h2><span class="muted small">{{ __('Pick a part no. or type freely. Cost defaults to the 6-month average.') }}</span></div>
    <div class="table-wrap"><table class="table lines-table" style="min-width:1400px">
      <thead><tr><th style="width:44px"></th><th style="min-width:120px">{{ __('Group') }}</th><th style="min-width:150px">{{ __('Part no.') }}</th><th style="min-width:100px">{{ __('Brand') }}</th><th style="min-width:220px">{{ __('Description') }}</th><th>{{ __('Qty') }}</th><th>{{ __('UOM') }}</th><th style="min-width:130px">{{ __('Unit price') }}</th><th style="min-width:110px">{{ __('Discount') }}</th><th style="min-width:130px">{{ __('Unit cost') }}</th><th style="min-width:130px">{{ __('Availability') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Margin') }}</th></tr></thead>
      <tbody data-lines>
        @foreach($lines as $i => $line) @include('quotations.line-row', ['i' => $i, 'line' => $line]) @endforeach
      </tbody>
    </table></div>
    <template data-line-template>@include('quotations.line-row', ['i' => '__I__', 'line' => ['item_group' => 'product', 'qty' => 1, 'uom' => 'Unit']])</template>
    <div class="card-body" style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap">
      <button type="button" class="btn small" data-add-line>+ {{ __('Add line') }}</button>
      <div class="grow"></div>
      <dl class="props" style="grid-template-columns:150px 170px">
        <dt>{{ __('Subtotal') }}</dt><dd class="right" data-subtotal>-</dd>
        <dt><label for="f_discount_amount">{{ __('Discount on total') }}</label></dt><dd><input id="f_discount_amount" type="number" step="any" min="0" name="discount_amount" value="{{ old('discount_amount', $q->discount_amount ? +$q->discount_amount : '') }}" data-total-disc></dd>
        <dt>PPN</dt><dd class="right" data-ppn-amount>-</dd>
        <dt><strong>{{ __('Total') }}</strong></dt><dd class="right"><strong data-total>-</strong></dd>
        <dt>{{ __('Margin') }}</dt><dd class="right" data-margin>-</dd>
      </dl>
    </div>
  </div>
  <datalist id="product-parts">@foreach($products as $p)<option value="{{ $p->part_no }}">{{ $p->name }}</option>@endforeach</datalist>
  <datalist id="availability"><option value="Ready"><option value="Ready limited"><option value="Indent 4-6 weeks"><option value="Indent 6-8 weeks"></datalist>
  <script type="application/json" id="product-catalog">@json($catalog)</script>

  @include('partials.payment-terms', ['terms' => $terms])

  <div class="card"><div class="card-body form-grid">
    <x-field name="terms" type="textarea" class="full" :label="__('Terms and conditions (printed)')" :value="$q->terms" rows="6"/>
    <x-field name="notes" type="textarea" class="full" :label="__('Internal notes')" :value="$q->notes"/>
  </div></div>
  @error('lines')<div class="alert error">{{ $message }}</div>@enderror
  <div class="actions">
    <button class="btn" type="submit" name="action" value="save">{{ __('Save draft') }}</button>
    <button class="btn primary" type="submit" name="action" value="submit">{{ __('Save and submit for approval') }}</button>
    <a class="btn" href="{{ $q->exists ? route('quotations.show', $q) : route('quotations.index') }}">{{ __('Cancel') }}</a>
  </div>
</form>
@endsection
