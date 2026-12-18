@extends('layouts.app')
@section('title', __('Receive goods'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Receive goods') }}</h1><div class="sub">{{ __('Open supplier POs to be delivered to the warehouse, earliest ETA first.') }}</div></div></div>
<div class="stack">
@forelse($orders as $po)
  <div class="card">
    <div class="card-head"><div class="grow"><strong class="mono">{{ $po->number }}</strong> · {{ $po->supplier->name }} <span class="muted small">{{ $po->date->format('d M Y') }}</span></div>
      <a class="btn small primary" href="{{ route('receiving.create', $po) }}">{{ __('Receive') }}</a></div>
    <div class="table-wrap"><table class="table"><tbody>
      @foreach($po->lines as $l)
        <tr><td class="mono" style="width:220px">{{ $l->product->part_no }}</td><td>{{ $l->description }}</td><td class="num">{{ __(':a of :b to come', ['a' => qty($l->qty - $l->qty_received), 'b' => qty($l->qty)]) }}</td>
          <td class="nowrap">ETA {{ $l->eta?->format('d M Y') ?? '-' }} @if($l->eta && $l->eta->isPast() && ! $l->eta->isToday())<span class="badge red">{{ __('overdue') }}</span>@endif</td></tr>
      @endforeach
    </tbody></table></div>
  </div>
@empty
  <div class="card"><div class="empty">{{ __('Nothing to receive.') }}</div></div>
@endforelse
</div>
@endsection
