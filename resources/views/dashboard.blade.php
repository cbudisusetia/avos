@extends('layouts.app')
@section('title', __('Dashboard'))
@section('content')
<div class="page-head"><div class="grow">
  <h1>{{ __('Good to see you, :name', ['name' => auth()->user()->name]) }}</h1>
  <div class="sub">{{ now()->translatedFormat('l, j F Y') }}</div>
</div></div>
@if($pendingApprovals)
  <div class="alert info"><a href="{{ route('approvals.index') }}">{{ __(':n item(s) waiting for your approval.', ['n' => $pendingApprovals]) }}</a></div>
@endif
@if($reviewProducts)
  <div class="alert info"><a href="{{ route('products.index', ['review' => 1]) }}">{{ __(':n products created from supplier POs need checking.', ['n' => $reviewProducts]) }}</a></div>
@endif
<div class="grid grid-4">
  <div class="card stat"><div class="label">{{ __('Customers') }}</div><div class="value">{{ number_format($counts['customers']) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Suppliers') }}</div><div class="value">{{ number_format($counts['suppliers']) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Products') }}</div><div class="value">{{ number_format($counts['products']) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Active users') }}</div><div class="value">{{ number_format($counts['users']) }}</div></div>
</div>
<div class="grid grid-2" style="margin-top:16px">
  <div class="card"><div class="card-head"><h2 class="grow">{{ __('ETA due soon or overdue') }}</h2>@can('stock.browse')<a class="small" href="{{ route('stock.incoming') }}">{{ __('All incoming') }}</a>@endcan</div>
    <div class="table-wrap"><table class="table"><tbody>
    @forelse($eta as $l)
      @php $late = $l->eta->isPast() && ! $l->eta->isToday(); @endphp
      <tr><td class="nowrap"><strong>{{ $l->eta->format('d M') }}</strong> @if($late)<span class="badge red">{{ __('overdue') }}</span>@endif</td><td class="mono small">{{ $l->product->part_no }}</td><td class="num">{{ qty($l->qty - $l->qty_received) }}</td><td class="small">{{ $l->purchaseOrder->number }}<div class="muted">{{ $l->purchaseOrder->supplier->name }}</div></td></tr>
    @empty
      <tr><td class="empty">{{ __('Nothing due.') }}</td></tr>
    @endforelse
    </tbody></table></div>
  </div>
  <div class="card"><div class="card-head"><h2 class="grow">{{ __('Supplier payments due (7 days)') }}</h2>@can('purchasing.manage')<a class="small" href="{{ route('supplier-invoices.index') }}">{{ __('All') }}</a>@endcan</div>
    <div class="table-wrap"><table class="table"><tbody>
    @forelse($supplierDue as $si)
      @php $late = $si->due_date->isPast() && ! $si->due_date->isToday(); @endphp
      <tr><td class="nowrap"><strong>{{ $si->due_date->format('d M') }}</strong> @if($late)<span class="badge red">{{ __('overdue') }}</span>@endif</td><td>{{ $si->supplier->name }}</td><td class="mono small">{{ $si->number }}</td><td class="num">{{ idr($si->total - $si->dp_deducted - $si->paid_amount) }}</td></tr>
    @empty
      <tr><td class="empty">{{ __('Nothing due.') }}</td></tr>
    @endforelse
    </tbody></table></div>
  </div>
</div>
@endsection
