@extends('layouts.app')
@section('title', $product->part_no)
@section('content')
<div class="page-head">
  <div class="grow"><h1 class="mono">{{ $product->part_no }}</h1><div class="sub">{{ $product->brand?->name }} · {{ $product->name }}</div></div>
  <div class="actions"><a class="btn" href="{{ route('stock.show', [$product, 'history' => request('history') ? null : 1]) }}">{{ request('history') ? __('Hide delivered') : __('Show delivered too') }}</a></div>
</div>
<div class="grid grid-4" style="margin-bottom:16px">
  <div class="card stat"><div class="label">{{ __('Free') }}</div><div class="value">{{ qty($summary['free']) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Reserved') }}</div><div class="value">{{ qty($summary['reserved']) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Incoming') }}</div><div class="value">{{ qty($summary['incoming']) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Next ETA') }}</div><div class="value" style="font-size:18px">{{ $summary['next_eta'] ? \Illuminate\Support\Carbon::parse($summary['next_eta'])->format('d M Y') : '-' }}</div></div>
</div>
<div class="card" style="margin-bottom:16px"><div class="card-head"><h2>{{ __('Units') }}</h2></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Serial no.') }}</th><th class="num">{{ __('Qty') }}</th><th>{{ __('Status') }}</th><th>{{ __('Received') }}</th><th>{{ __('Supplier PO') }}</th>@if($canCost)<th class="num">{{ __('Unit cost') }}</th>@endif<th>{{ __('Allocated / delivered to') }}</th></tr></thead>
    <tbody>
    @forelse($units as $u)
      <tr>
        <td class="mono">{{ $u->serial_no ?? '-' }}</td>
        <td class="num">{{ qty($u->qty) }}</td>
        <td>@include('partials.unit-status', ['status' => $u->status]) @if($u->is_demo)<span class="badge amber">{{ __('Demo') }}</span>@endif</td>
        <td class="nowrap">{{ $u->received_date?->format('d M Y') }}</td>
        <td class="mono small">{{ $u->poLine?->purchaseOrder?->number }}<div class="muted">{{ $u->supplier?->name }}</div></td>
        @if($canCost)<td class="num">{{ idr($u->unit_cost) }}</td>@endif
        <td class="small">{{ $u->reservedProject?->code }} {{ $u->project?->code }} {{ $u->customer?->name }} @if($u->warranty_end)<div class="muted">{{ __('Warranty until :d', ['d' => $u->warranty_end->format('d M Y')]) }}</div>@endif</td>
      </tr>
    @empty
      <tr><td colspan="7" class="empty">{{ __('No units.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
</div>
@if($incoming->count())
<div class="card"><div class="card-head"><h2>{{ __('Incoming') }}</h2></div>
  <div class="table-wrap"><table class="table"><tbody>
  @foreach($incoming as $l)
    <tr><td class="mono">{{ $l->purchaseOrder->number }}</td><td>{{ $l->purchaseOrder->supplier->name }}</td><td class="num">{{ qty($l->qty - $l->qty_received) }}</td><td>ETA {{ $l->eta?->format('d M Y') ?? '-' }}</td></tr>
  @endforeach
  </tbody></table></div>
</div>
@endif
@endsection
