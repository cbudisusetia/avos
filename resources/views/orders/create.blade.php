@extends('layouts.app')
@section('title', __('New customer PO'))
@section('content')
@php
  $u = auth()->user();
  $lines = old('lines', [['item_group' => 'product', 'qty' => 1, 'uom' => 'Unit']]);
  $catalog = $products->mapWithKeys(fn ($p) => [$p->part_no => ['name' => $p->name, 'uom' => $p->uom, 'brand' => $p->brand?->name, 'group' => $p->item_group, 'price' => $p->list_price ? +$p->list_price : null, 'cost' => $p->costStats(), 'stock' => $p->item_group === 'product' ? $p->stockSummary() : null]]);
@endphp
<div class="page-head"><div class="grow"><h1>{{ __('New customer PO') }}</h1>
  <div class="sub">@if($quotation){{ __('From quotation') }} <a class="mono" href="{{ route('quotations.show', $quotation) }}">{{ $quotation->displayNumber() }}</a> · {{ $quotation->customer->name }}@else{{ __('Repeat order without quotation: type the lines below.') }}@endif</div>
</div></div>
@if($overdue)<div class="alert error">{{ __('This customer has :n overdue invoice(s). Only a superuser can continue with the override.', ['n' => $overdue]) }}</div>@endif
<form method="POST" action="{{ route('orders.store') }}" enctype="multipart/form-data" class="stack" @unless($quotation) data-po-form data-ppn="{{ \App\Models\Setting::get('ppn_rate', 11) }}" data-min-margin="{{ \App\Models\Setting::get('min_margin_pct', 10) }}" @endunless>
  @csrf
  @if($quotation)<input type="hidden" name="quotation_id" value="{{ $quotation->id }}"><input type="hidden" name="customer_id" value="{{ $quotation->customer_id }}">@endif
  <div class="card"><div class="card-head"><h2>{{ __('Customer PO') }}</h2></div><div class="card-body form-grid">
    @unless($quotation)<x-field name="customer_id" type="select" :label="__('Customer')" :value="$customerId" required :options="$customers->pluck('name', 'id')"/>@endunless
    <x-field name="end_user_id" type="select" :label="__('End user (if the customer is a reseller or contractor)')" :options="$customers->pluck('name', 'id')"/>
    <x-field name="site_id" type="select" :label="__('Deliver to site')" :value="$quotation?->site_id" :options="$customers->flatMap(fn ($c) => $c->sites->mapWithKeys(fn ($s) => [$s->id => $c->code.' · '.$s->name]))"/>
    <x-field name="customer_po_no" :label="__('Customer PO number')" required/>
    <x-field name="customer_po_date" type="date" :label="__('Customer PO date')" :value="now()->toDateString()" required/>
    <x-field name="po_file" type="file" :label="__('Customer PO file (PDF/photo)')"/>
    <x-field name="notes" type="textarea" class="full" :label="__('Notes')"/>
  </div></div>

  <div class="card"><div class="card-head"><h2>{{ __('Kind of order') }}</h2></div><div class="card-body stack">
    <label class="check"><input type="radio" name="kind" value="simple" @checked(old('kind', 'simple') === 'simple') data-toggle-target="#project-fields" data-toggle-off> <span><strong>{{ __('Simple order') }}</strong> · {{ __('PO, DO, invoice. No BAST, warranty starts at DO.') }}</span></label>
    <label class="check"><input type="radio" name="kind" value="project" @checked(old('kind') === 'project') data-toggle-target="#project-fields"> <span><strong>{{ __('Project') }}</strong> · {{ __('With implementation and BAST. Warranty starts at BAST.') }}</span></label>
    <div id="project-fields" class="form-grid" @if(old('kind') !== 'project') hidden @endif>
      <x-field name="project_id" type="select" :label="__('Add to existing project')" :options="$projects->mapWithKeys(fn ($p) => [$p->id => $p->code.' · '.$p->name])" :placeholder="__('New project')"/>
      <x-field name="project_name" :label="__('New project name')" :value="$quotation?->subject"/>
      <x-field name="pm_user_id" type="select" :label="__('Project manager')" :options="$pms->pluck('name', 'id')"/>
      <x-field name="est_start_date" type="date" :label="__('Indicative start (sets PRJ-YYMM)')"/>
    </div>
  </div></div>

  @if($quotation)
    <div class="card"><div class="card-head"><h2>{{ __('Lines from quotation') }}</h2></div><div class="table-wrap"><table class="table">
      <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit price') }}</th><th class="num">{{ __('Total') }}</th></tr></thead>
      <tbody>@foreach($quotation->lines as $l)<tr><td class="mono">{{ $l->part_no ?? '-' }}</td><td>{{ $l->description }}</td><td class="num">{{ qty($l->qty) }} {{ $l->uom }}</td><td class="num">{{ idr($l->unit_price) }}</td><td class="num">{{ idr($l->line_total) }}</td></tr>@endforeach</tbody>
      <tfoot><tr><th colspan="4" class="right">{{ __('Total incl. PPN') }}</th><th class="num">{{ idr($quotation->total) }}</th></tr></tfoot>
    </table></div></div>
  @else
    <div class="card">
      <div class="card-head"><h2 class="grow">{{ __('Lines') }}</h2></div>
      <div class="table-wrap"><table class="table lines-table" style="min-width:1400px">
        <thead><tr><th style="width:44px"></th><th style="min-width:120px">{{ __('Group') }}</th><th style="min-width:150px">{{ __('Part no.') }}</th><th style="min-width:100px">{{ __('Brand') }}</th><th style="min-width:220px">{{ __('Description') }}</th><th>{{ __('Qty') }}</th><th>{{ __('UOM') }}</th><th style="min-width:130px">{{ __('Unit price') }}</th><th style="min-width:110px">{{ __('Discount') }}</th><th style="min-width:130px">{{ __('Unit cost') }}</th><th style="min-width:130px">{{ __('Availability') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Margin') }}</th></tr></thead>
        <tbody data-lines>@foreach($lines as $i => $line) @include('quotations.line-row', ['i' => $i, 'line' => $line]) @endforeach</tbody>
      </table></div>
      <template data-line-template>@include('quotations.line-row', ['i' => '__I__', 'line' => ['item_group' => 'product', 'qty' => 1, 'uom' => 'Unit']])</template>
      <div class="card-body" style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap">
        <button type="button" class="btn small" data-add-line>+ {{ __('Add line') }}</button>
        <div class="grow"></div>
        <dl class="props" style="grid-template-columns:150px 170px">
          <dt>{{ __('Subtotal') }}</dt><dd class="right" data-subtotal>-</dd>
          <dt><label for="f_discount_amount">{{ __('Discount on total') }}</label></dt><dd><input id="f_discount_amount" type="number" step="any" min="0" name="discount_amount" value="{{ old('discount_amount') }}" data-total-disc></dd>
          <dt>PPN</dt><dd class="right" data-ppn-amount>-</dd>
          <dt><strong>{{ __('Total') }}</strong></dt><dd class="right"><strong data-total>-</strong></dd>
          <dt>{{ __('Margin') }}</dt><dd class="right" data-margin>-</dd>
        </dl>
      </div>
    </div>
    <datalist id="product-parts">@foreach($products as $p)<option value="{{ $p->part_no }}">{{ $p->name }}</option>@endforeach</datalist>
    <datalist id="availability"><option value="Ready"><option value="Indent 4-6 weeks"></datalist>
    <script type="application/json" id="product-catalog">@json($catalog)</script>
    @include('partials.payment-terms', ['terms' => $terms])
  @endif

  @if($overdue && $u->isSuperuser())<label class="check alert error"><input type="checkbox" name="overdue_override" value="1"> {{ __('I approve this order despite the overdue invoices (override).') }}</label>@endif
  @error('customer_id')<div class="alert error">{{ $message }}</div>@enderror
  @error('overdue_override')<div class="alert error">{{ $message }}</div>@enderror
  <div class="actions">
    <button class="btn primary">{{ __('Save customer PO') }}</button>
    <a class="btn" href="{{ $quotation ? route('quotations.show', $quotation) : route('orders.index') }}">{{ __('Cancel') }}</a>
  </div>
</form>
@endsection
