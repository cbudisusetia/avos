@extends('layouts.app')
@section('title', __('Brands'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Brands') }}</h1></div></div>
<div class="card" style="max-width:720px">
  <div class="card-head"><form method="POST" action="{{ route('brands.store') }}" class="filters grow">@csrf
    <input type="text" name="name" placeholder="{{ __('New brand, e.g. Poly') }}" aria-label="{{ __('Brand name') }}" required style="width:260px"><button class="btn small primary">{{ __('Add') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Brand') }}</th><th class="num">{{ __('Products') }}</th><th></th></tr></thead>
    <tbody>
    @forelse($brands as $b)
      <tr><td colspan="3">
        <form method="POST" action="{{ route('brands.update', $b) }}" class="filters">@csrf @method('PUT')
          <input type="text" name="name" value="{{ $b->name }}" aria-label="{{ __('Brand name') }}" style="width:260px">
          <x-check name="is_active" :label="__('Active')" :checked="$b->is_active"/>
          <span class="muted small">{{ __(':n products', ['n' => $b->products_count]) }}</span>
          <button class="btn small">{{ __('Save') }}</button>
        </form>
      </td></tr>
    @empty
      <tr><td colspan="3" class="empty">{{ __('No brands yet.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
</div>
@endsection
