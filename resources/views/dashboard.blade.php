@extends('layouts.app')
@section('title', __('Dashboard'))
@section('content')
<div class="page-head"><div class="grow">
  <h1>{{ __('Good to see you, :name', ['name' => auth()->user()->name]) }}</h1>
  <div class="sub">{{ now()->translatedFormat('l, j F Y') }}</div>
</div></div>
@if($reviewProducts)
  <div class="alert info"><a href="{{ route('products.index', ['review' => 1]) }}">{{ __(':n products created from supplier POs need checking.', ['n' => $reviewProducts]) }}</a></div>
@endif
<div class="grid grid-4">
  <div class="card stat"><div class="label">{{ __('Customers') }}</div><div class="value">{{ number_format($counts['customers']) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Suppliers') }}</div><div class="value">{{ number_format($counts['suppliers']) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Products') }}</div><div class="value">{{ number_format($counts['products']) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Active users') }}</div><div class="value">{{ number_format($counts['users']) }}</div></div>
</div>
<div class="card" style="margin-top:16px"><div class="card-head"><h2>{{ __('Reminders') }}</h2></div>
  <div class="empty">{{ __('Invoice, supplier payment, ETA, warranty and demo-loan reminders will appear here as those modules go live.') }}</div>
</div>
@endsection
