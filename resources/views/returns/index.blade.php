@extends('layouts.app')
@section('title', __('Returns / RMA'))
@section('content')
@php $res = ['restock' => __('Back to stock'), 'rma' => __('RMA (repair / claim)'), 'replace' => __('Replaced from stock'), 'credit' => __('Credit (nota retur)')]; @endphp
<div class="page-head"><div class="grow"><h1>{{ __('Returns / RMA') }}</h1><div class="sub">{{ __('Goods coming back from customers: to stock, for repair or claim, replaced, or credited.') }}</div></div></div>
<div class="card" style="margin-bottom:16px"><div class="card-body">
  <form method="GET" action="{{ route('returns.create') }}" class="filters">
    <label class="grow">{{ __('New return from DO') }}
      <select name="delivery" required style="width:100%">
        <option value=""></option>
        @foreach($dos as $d)<option value="{{ $d->id }}">{{ $d->number }} · {{ $d->customer->name }} · {{ $d->date->format('d M Y') }}</option>@endforeach
      </select></label>
    <button class="btn primary">{{ __('Continue') }}</button>
  </form>
</div></div>
<div class="card">
  <div class="card-head"><div class="filters grow">
    <a class="btn small {{ $tab === 'open' ? 'primary' : '' }}" href="?tab=open">{{ __('Open RMA') }} ({{ $openCount }})</a>
    <a class="btn small {{ $tab === 'closed' ? 'primary' : '' }}" href="?tab=closed">{{ __('Closed') }}</a>
  </div></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('No.') }}</th><th>{{ __('Date') }}</th><th>{{ __('Customer') }}</th><th>DO</th><th>{{ __('Units') }}</th><th>{{ __('Resolution') }}</th></tr></thead>
    <tbody>
    @forelse($returns as $r)
      <tr><td class="mono nowrap"><a href="{{ route('returns.show', $r) }}">{{ $r->number }}</a></td><td class="nowrap">{{ $r->date->format('d M Y') }}</td><td>{{ $r->customer->name }}</td>
        <td class="mono small">{{ $r->deliveryOrder?->number }}</td>
        <td class="small">@foreach($r->units as $x)<div><span class="mono">{{ $x->product->part_no }}</span> × {{ qty($x->qty) }}</div>@endforeach</td>
        <td><span class="badge {{ $r->status === 'open' ? 'amber' : '' }}">{{ $res[$r->resolution] ?? $r->resolution }}</span></td></tr>
    @empty
      <tr><td colspan="6" class="empty">{{ $tab === 'open' ? __('No open RMA.') : __('No returns yet.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>{{ $returns->links() }}
</div>
@endsection
