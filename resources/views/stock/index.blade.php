@extends('layouts.app')
@section('title', __('Stock'))
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ __('Stock') }}</h1><div class="sub">{{ __('Warehouse Tanjung Duren. Only superusers, operations and the warehouse see this list.') }}</div></div>
  <div class="actions"><a class="btn" href="{{ route('export', 'stock') }}">Excel</a><a class="btn" href="{{ route('stock.incoming') }}">{{ __('Incoming / ETA') }}</a><a class="btn" href="{{ route('stock.serial') }}">{{ __('Serial search') }}</a><a class="btn" href="{{ route('stock-adjustments.index') }}">{{ __('Stock corrections') }}</a></div>
</div>
@if($canCost && $value !== null)<div class="card stat" style="margin-bottom:16px;max-width:320px"><div class="label">{{ __('Stock value (purchase cost)') }}</div><div class="value" style="font-size:20px">{{ idr($value) }}</div></div>@endif
<div class="card" id="replace">
  <div class="card-head"><div class="grow"><strong>{{ __('Must be replaced') }}</strong> @if($debts->count())<span class="badge red">{{ $debts->count() }}</span>@endif
    <div class="muted small">{{ __('Spare, backup or borrowed units that were used before stock arrived. Give them back or replace them, then mark as replaced.') }}</div></div></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Name') }}</th><th class="num">{{ __('Qty') }}</th><th>{{ __('Notes') }}</th><th>{{ __('Since') }}</th><th></th></tr></thead>
    <tbody>
    @forelse($debts as $debt)
      <tr>
        <td class="mono"><a href="{{ route('stock.show', $debt->product) }}">{{ $debt->product->part_no }}</a></td>
        <td class="small">{{ $debt->product->name }}</td>
        <td class="num">{{ +$debt->qty }}</td>
        <td><form method="POST" action="{{ route('stock-debts.update', $debt) }}" style="display:flex;gap:6px">@csrf @method('PUT')
          <input type="text" name="note" value="{{ $debt->note }}" placeholder="{{ __('Borrowed from whom / used for what') }}" aria-label="{{ __('Notes') }}" style="min-width:220px">
          <button class="btn small">{{ __('Save') }}</button></form></td>
        <td class="nowrap small">{{ $debt->created_at->format('d M Y') }}</td>
        <td><form method="POST" action="{{ route('stock-debts.settle', $debt) }}" style="display:flex;gap:6px;align-items:center">@csrf
          <label class="check small"><input type="checkbox" name="from_stock" value="1"> {{ __('Take from stock') }}</label>
          <button class="btn small" data-confirm="{{ __('Mark this item as replaced?') }}">{{ __('Replaced') }}</button></form></td>
      </tr>
    @empty
      <tr><td colspan="6" class="empty">{{ __('Nothing to replace.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  <div class="card-body" style="border-top:1px solid var(--border)">
    <form method="POST" action="{{ route('stock-debts.store') }}" class="filters">@csrf
      <input type="text" name="part_no" placeholder="{{ __('Part no.') }}" required aria-label="{{ __('Part no.') }}">
      <input type="number" name="qty" step="0.01" min="0.01" value="1" style="width:90px" aria-label="{{ __('Qty') }}">
      <input type="text" name="note" placeholder="{{ __('Borrowed from whom / used for what') }}" aria-label="{{ __('Notes') }}" style="min-width:260px">
      <button class="btn small">{{ __('Add') }}</button>
    </form>
    @error('part_no')<div class="error small" style="color:var(--red)">{{ $message }}</div>@enderror @error('from_stock')<div class="error small" style="color:var(--red)">{{ $message }}</div>@enderror
  </div>
</div>
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search part no. or name') }}" aria-label="{{ __('Search') }}">
    <label class="check"><input type="checkbox" name="all" value="1" @checked(request('all'))> {{ __('Include items with no stock') }}</label>
    <button class="btn small">{{ __('Search') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Name') }}</th><th class="num">{{ __('Free') }}</th><th class="num">{{ __('Reserved') }}</th><th class="num">{{ __('Demo') }}</th><th class="num">{{ __('In service') }}</th><th class="num">{{ __('Incoming') }}</th><th>{{ __('Next ETA') }}</th><th>{{ __('Stock age') }}</th><th>{{ __('Last sold') }}</th></tr></thead>
    <tbody>
    @forelse($products as $p)
      <tr>
        <td class="mono"><a href="{{ route('stock.show', $p) }}">{{ $p->part_no }}</a><div class="muted small">{{ $p->brand?->name }}</div></td>
        <td>{{ $p->name }}</td>
        <td class="num"><strong>{{ qty($p->free_qty ?? 0) }}</strong></td>
        <td class="num">{{ qty($p->reserved_qty ?? 0) }}</td>
        <td class="num">{{ qty($p->demo_qty ?? 0) }}</td>
        <td class="num">{{ qty($p->service_qty ?? 0) }}</td>
        <td class="num">{{ qty($p->incoming_qty ?? 0) }}</td>
        <td class="nowrap">{{ $p->next_eta ? \Illuminate\Support\Carbon::parse($p->next_eta)->format('d M Y') : '-' }}</td>
        <td class="nowrap">@include('stock.partials.age', ['a' => $ages[$p->id] ?? null])</td>
        <td class="nowrap small">@if($ages[$p->id]['last_sold'] ?? null){{ $ages[$p->id]['last_sold']->format('d M Y') }}@if($ages[$p->id]['last_invoice'])<div class="muted mono">{{ $ages[$p->id]['last_invoice'] }}</div>@endif @else<span class="muted">{{ __('Never') }}</span>@endif</td>
      </tr>
    @empty
      <tr><td colspan="10" class="empty">{{ __('No stock yet. Stock appears when goods are received on a supplier PO.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  <div class="muted small" style="padding:8px 16px">{{ __('Stock age = days since the oldest unit on hand arrived. * = estimated from the last supplier PO (opening stock has no receipt date).') }}</div>
  {{ $products->links() }}
</div>
@endsection
