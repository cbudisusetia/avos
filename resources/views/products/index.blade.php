@extends('layouts.app')
@section('title', __('Products'))
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ __('Products & services') }}</h1>
  @if($reviewCount)<div class="sub"><a href="{{ route('products.index', ['review' => 1]) }}"><span class="badge amber">{{ __(':n to check', ['n' => $reviewCount]) }}</span></a></div>@endif</div>
  @can('products.manage')<div class="actions"><a class="btn primary" href="{{ route('products.create') }}">{{ __('New product') }}</a></div>@endcan
</div>
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search part no. or name') }}" aria-label="{{ __('Search') }}">
    <select name="brand" aria-label="{{ __('Brand') }}"><option value="">{{ __('All brands') }}</option>@foreach($brands as $b)<option value="{{ $b->id }}" @selected(request('brand') == $b->id)>{{ $b->name }}</option>@endforeach</select>
    <select name="group" aria-label="{{ __('Group') }}"><option value="">{{ __('Products and services') }}</option><option value="product" @selected(request('group') === 'product')>{{ __('Products') }}</option><option value="service" @selected(request('group') === 'service')>{{ __('Services') }}</option></select>
    <button class="btn small">{{ __('Search') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Name') }}</th><th>{{ __('Brand') }}</th><th>{{ __('Category') }}</th><th>{{ __('UOM') }}</th><th></th></tr></thead>
    <tbody>
    @forelse($products as $p)
      <tr>
        <td class="mono"><a href="{{ route('products.show', $p) }}">{{ $p->part_no }}</a></td>
        <td>{{ $p->name }} @if($p->needs_review)<span class="badge amber">{{ __('to check') }}</span>@endif @unless($p->is_active)<span class="badge">{{ __('Inactive') }}</span>@endunless</td>
        <td>{{ $p->brand?->name ?? '-' }}</td>
        <td>{{ $p->category?->name ?? '-' }}</td>
        <td>{{ $p->uom }}</td>
        <td>@if($p->item_group === 'service')<span class="badge blue">{{ __('Service') }}</span>@endif @if($p->is_serial_tracked)<span class="badge">{{ __('Serial') }}</span>@endif @if($p->pph23_applicable)<span class="badge">PPh 23</span>@endif</td>
      </tr>
    @empty
      <tr><td colspan="6" class="empty">{{ __('No products yet. Products also get created automatically from supplier POs.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $products->links() }}
</div>
@endsection
