@extends('layouts.app')
@section('title', __('Incoming / ETA'))
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ __('Incoming / ETA') }}</h1><div class="sub">{{ __('Everything ordered from suppliers and not yet received, by ETA at the warehouse.') }}</div></div>
  <div class="actions"><a class="btn {{ request('overdue') ? 'primary' : '' }}" href="{{ route('stock.incoming', ['overdue' => request('overdue') ? null : 1]) }}">{{ __('Overdue only') }}</a></div>
</div>
<div class="card"><div class="table-wrap"><table class="table">
  <thead><tr><th>ETA</th><th>{{ __('Part no.') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Qty to come') }}</th><th>{{ __('Supplier PO') }}</th><th>{{ __('ETA changes') }}</th></tr></thead>
  <tbody>
  @forelse($lines as $l)
    @php $late = $l->eta && $l->eta->isPast() && ! $l->eta->isToday(); @endphp
    <tr>
      <td class="nowrap"><strong>{{ $l->eta?->format('d M Y') ?? '-' }}</strong> @if($late)<span class="badge red">{{ __('overdue') }}</span>@endif</td>
      <td class="mono">{{ $l->product->part_no }}<div class="muted small">{{ $l->product->brand?->name }}</div></td>
      <td>{{ $l->description }} @if($l->purchaseOrder->is_drop_ship)<span class="badge">{{ __('Drop ship') }}</span>@endif</td>
      <td class="num">{{ qty($l->qty - $l->qty_received) }}</td>
      <td class="mono small">@can('purchasing.manage')<a href="{{ route('purchase-orders.show', $l->purchaseOrder) }}">{{ $l->purchaseOrder->number }}</a>@else{{ $l->purchaseOrder->number }}@endcan<div class="muted">{{ $l->purchaseOrder->supplier->name }}</div></td>
      <td class="small">{{ $l->etaChanges->count() ?: '-' }}</td>
    </tr>
  @empty
    <tr><td colspan="6" class="empty">{{ __('Nothing incoming.') }}</td></tr>
  @endforelse
  </tbody>
</table></div></div>
@endsection
