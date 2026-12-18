@extends('layouts.app')
@section('title', __('Stock'))
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ __('Stock') }}</h1><div class="sub">{{ __('Warehouse Tanjung Duren. Only superusers, operations and the warehouse see this list.') }}</div></div>
  <div class="actions"><a class="btn" href="{{ route('export', 'stock') }}">Excel</a><a class="btn" href="{{ route('stock.incoming') }}">{{ __('Incoming / ETA') }}</a><a class="btn" href="{{ route('stock.serial') }}">{{ __('Serial search') }}</a></div>
</div>
@if($canCost && $value !== null)<div class="card stat" style="margin-bottom:16px;max-width:320px"><div class="label">{{ __('Stock value (purchase cost)') }}</div><div class="value" style="font-size:20px">{{ idr($value) }}</div></div>@endif
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search part no. or name') }}" aria-label="{{ __('Search') }}">
    <label class="check"><input type="checkbox" name="all" value="1" @checked(request('all'))> {{ __('Include items with no stock') }}</label>
    <button class="btn small">{{ __('Search') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Name') }}</th><th class="num">{{ __('Free') }}</th><th class="num">{{ __('Reserved') }}</th><th class="num">{{ __('Demo') }}</th><th class="num">{{ __('In service') }}</th><th class="num">{{ __('Incoming') }}</th><th>{{ __('Next ETA') }}</th></tr></thead>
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
      </tr>
    @empty
      <tr><td colspan="8" class="empty">{{ __('No stock yet. Stock appears when goods are received on a supplier PO.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $products->links() }}
</div>
@endsection
