@extends('layouts.app')
@section('title', $product->part_no)
@php $idr = fn ($v) => $v === null ? '-' : 'Rp '.number_format($v, 0, ',', '.'); @endphp
@section('content')
<div class="page-head">
  <div class="grow"><h1 class="mono">{{ $product->part_no }}</h1><div class="sub">{{ $product->brand?->name }} · {{ $product->name }}</div></div>
  @can('products.manage')<div class="actions"><a class="btn" href="{{ route('products.edit', $product) }}">{{ __('Edit') }}</a></div>@endcan
</div>
@if($product->needs_review)<div class="alert info">{{ __('This product was created automatically from a supplier PO. Please check the description, brand and part number.') }}</div>@endif
<div class="grid grid-2">
  <div class="card"><div class="card-head"><h2>{{ __('Details') }}</h2></div><div class="card-body"><dl class="props">
    <dt>{{ __('Category') }}</dt><dd>{{ $product->category?->name ?? '-' }} @if($product->isService())<span class="badge blue">{{ __('Service') }}</span>@endif</dd>
    <dt>{{ __('Description') }}</dt><dd>{!! nl2br(e($product->description ?? '-')) !!}</dd>
    <dt>{{ __('UOM') }}</dt><dd>{{ $product->uom }}</dd>
    <dt>{{ __('Serial tracked') }}</dt><dd>{{ $product->is_serial_tracked ? __('Yes') : __('No') }}</dd>
    <dt>PPh 23</dt><dd>{{ $product->pph23_applicable ? __('Yes') : __('No') }}</dd>
    <dt>{{ __('Warranty') }}</dt><dd>{{ $product->warranty_months ? __(':n months', ['n' => $product->warranty_months]) : '-' }}</dd>
    <dt>{{ __('Coretax code') }}</dt><dd class="mono">{{ $product->coretax_code ?? '-' }}</dd>
  </dl></div></div>
  <div class="stack">
    <div class="card"><div class="card-head"><h2>{{ __('Stock') }}</h2></div><div class="card-body grid grid-3">
      <div><div class="muted small">{{ __('Free') }}</div><div style="font-size:20px;font-weight:700">{{ +$stock['free'] }}</div></div>
      <div><div class="muted small">{{ __('Reserved') }}</div><div style="font-size:20px;font-weight:700">{{ +$stock['reserved'] }}</div></div>
      <div><div class="muted small">{{ __('Incoming') }}</div><div style="font-size:20px;font-weight:700">{{ +$stock['incoming'] }}</div>@if($stock['next_eta'])<div class="muted small">ETA {{ $stock['next_eta'] }}</div>@endif</div>
    </div></div>
    @if($cost)
    <div class="card"><div class="card-head"><h2>{{ __('Cost (last :m months)', ['m' => $cost['months']]) }}</h2></div><div class="card-body"><dl class="props">
      <dt>{{ __('Weighted average') }}</dt><dd><strong>{{ $idr($cost['avg']) }}</strong> @if($cost['basis'] === 'manual')<span class="badge">{{ __('manual') }}</span>@endif</dd>
      <dt>{{ __('Last') }}</dt><dd>{{ $cost['last'] ? $idr($cost['last']['cost']).' · '.$cost['last']['supplier'] : '-' }}</dd>
      <dt>{{ __('Lowest') }}</dt><dd>{{ $cost['min'] ? $idr($cost['min']['cost']).' · '.$cost['min']['supplier'] : '-' }}</dd>
      <dt>{{ __('Highest') }}</dt><dd>{{ $cost['max'] ? $idr($cost['max']['cost']).' · '.$cost['max']['supplier'] : '-' }}</dd>
      <dt>{{ __('Manual cost') }}</dt><dd>{{ $idr($cost['manual']) }} @if($cost['manual_date'])<span class="muted small">({{ $cost['manual_date'] }})</span>@endif</dd>
      <dt>{{ __('List price') }}</dt><dd>{{ $idr($product->list_price) }}</dd>
    </dl></div></div>
    @endif
    <div class="card"><div class="card-head"><h2>{{ __('Equivalent part numbers') }}</h2></div><div class="card-body">
      @forelse($product->aliases as $alias)
        <div style="display:flex;gap:8px;align-items:center;margin-bottom:6px"><span class="mono">{{ $alias->part_no }}</span><span class="muted small">{{ $alias->note }}</span>
        @can('products.manage')<form method="POST" action="{{ route('products.aliases.destroy', [$product, $alias]) }}" class="inline">@csrf @method('DELETE')<button class="btn small danger" data-confirm="{{ __('Remove this alias?') }}">{{ __('Remove') }}</button></form>@endcan</div>
      @empty
        <p class="muted" style="margin:0">{{ __('None.') }}</p>
      @endforelse
      @can('products.manage')
      <form method="POST" action="{{ route('products.aliases.store', $product) }}" class="filters" style="margin-top:10px">@csrf
        <input type="text" name="part_no" placeholder="{{ __('Part no.') }}" aria-label="{{ __('Part no.') }}" required style="width:180px">
        <input type="text" name="note" placeholder="{{ __('Note') }}" aria-label="{{ __('Note') }}" style="width:180px">
        <button class="btn small">{{ __('Add') }}</button>
      </form>
      @endcan
    </div></div>
  </div>
</div>
@include('partials.notes', ['model' => $product, 'type' => 'product'])
@endsection
