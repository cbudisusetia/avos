@extends('layouts.app')
@section('title', __('Warranty & service'))
@section('content')
@php $tabs = ['soon' => __('Ending in 90 days'), 'active' => __('Under warranty'), 'expired' => __('Expired'), 'pending' => __('Waiting for BAST'), 'all' => __('All delivered')]; @endphp
<div class="page-head">
  <div class="grow"><h1>{{ __('Warranty & service') }}</h1><div class="sub">{{ __('Warranty starts at DO for simple orders and at BAST for projects. Sales get a reminder 60 and 30 days before it ends.') }}</div></div>
  <div class="actions"><a class="btn" href="{{ route('export', 'warranty') }}">Excel</a>@can('service.manage')<a class="btn" href="{{ route('service.index') }}">{{ __('Service contracts') }}</a>@endcan</div>
</div>
<div class="card" style="margin-bottom:16px">
  <div class="card-head"><form class="filters grow" method="GET">
    <select name="filter" aria-label="{{ __('Show') }}">@foreach($tabs as $k => $v)<option value="{{ $k }}" @selected($filter === $k)>{{ $v }}</option>@endforeach</select>
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Serial, part no., customer, project') }}" aria-label="{{ __('Search') }}">
    <button class="btn small">{{ __('Search') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Serial no.') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Project') }}</th><th>DO</th><th>{{ __('Warranty start') }}</th><th>{{ __('Warranty end') }}</th></tr></thead>
    <tbody>
    @forelse($units as $u)
      @php $days = $u->warranty_end ? (int) now()->startOfDay()->diffInDays($u->warranty_end, false) : null; @endphp
      <tr>
        <td class="mono">{{ $u->product->part_no }}<div class="muted small">{{ $u->product->name }}</div></td>
        <td class="mono">{{ $u->serial_no ?? '-' }}</td>
        <td>{{ $u->customer?->name }}</td>
        <td class="mono small">{{ $u->project?->code ?? '-' }}</td>
        <td class="mono small">{{ $u->deliveryLine?->deliveryOrder?->number }}</td>
        <td class="nowrap">{{ $u->warranty_start?->format('d M Y') ?? __('at BAST') }}</td>
        <td class="nowrap">@if($u->warranty_end){{ $u->warranty_end->format('d M Y') }} <span class="badge {{ $days < 0 ? '' : ($days <= 30 ? 'red' : ($days <= 90 ? 'amber' : 'green')) }}">{{ $days < 0 ? __('expired') : __(':n d', ['n' => $days]) }}</span>@else - @endif</td>
      </tr>
    @empty
      <tr><td colspan="7" class="empty">{{ __('Nothing here.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $units->links() }}
</div>
@endsection
