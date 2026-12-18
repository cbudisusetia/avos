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
@if($money)
<div class="grid grid-4">
  <div class="card stat"><div class="label">{{ $scopeAll ? __('Receivables') : __('My receivables') }}</div><div class="value" style="font-size:20px">{{ idr($money['receivable']) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Overdue') }}</div><div class="value" style="font-size:20px;color:{{ $money['overdue'] > 0 ? 'var(--red)' : 'inherit' }}">{{ idr($money['overdue']) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Invoiced this month (DPP)') }}</div><div class="value" style="font-size:20px">{{ idr($money['invoiced_month']) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Customer POs this month (DPP)') }}</div><div class="value" style="font-size:20px">{{ idr($money['orders_month']) }}</div><div class="muted small">{{ __('Open quotations') }}: {{ idr($money['pipeline']) }}</div></div>
</div>
<div class="grid grid-2" style="margin-top:16px">
  <div class="card"><div class="card-head"><h2 class="grow">{{ __('Receivables by age') }}</h2></div><div class="card-body stack">
    @php $max = max(1, max($money['aging'])); $names = ['current' => __('Not due'), '1-30' => __('1-30 days late'), '31-60' => __('31-60 days late'), '60+' => __('Over 60 days late')]; @endphp
    @foreach($money['aging'] as $k => $v)
      <div style="display:grid;grid-template-columns:130px 1fr 140px;gap:10px;align-items:center"><span class="small">{{ $names[$k] }}</span>
        <div style="background:var(--bg);border-radius:4px;height:12px"><div style="width:{{ round($v / $max * 100) }}%;height:12px;border-radius:4px;background:{{ $k === 'current' ? 'var(--blue)' : ($k === '60+' ? 'var(--red)' : 'var(--orange)') }}"></div></div>
        <span class="num small">{{ idr($v) }}</span></div>
    @endforeach
  </div></div>
  <div class="card"><div class="card-head"><h2 class="grow">{{ __('Overdue invoices') }}</h2>@can('invoices.manage')<a class="small" href="{{ route('invoices.index', ['status' => 'overdue']) }}">{{ __('All') }}</a>@endcan</div>
    <div class="table-wrap"><table class="table"><tbody>
    @forelse($overdueList as $inv)
      <tr><td class="nowrap"><strong>{{ $inv->due_date->format('d M') }}</strong> <span class="badge red">{{ (int) $inv->due_date->diffInDays(now()) }} {{ __('d') }}</span></td><td>{{ $inv->customer->name }}</td><td class="mono small">@can('invoices.manage')<a href="{{ route('invoices.show', $inv) }}">{{ $inv->number }}</a>@else{{ $inv->number }}@endcan</td><td class="num">{{ idr($inv->balance()) }}</td></tr>
    @empty
      <tr><td class="empty">{{ __('Nothing overdue.') }}</td></tr>
    @endforelse
    </tbody></table></div></div>
</div>
@endif
<div class="grid grid-4" style="margin-top:16px">
  @if($myQuotes)<a class="card stat" href="{{ route('quotations.index') }}"><div class="label">{{ __('Quotations in progress') }}</div><div class="value">{{ $myQuotes }}</div></a>@endif
  @can('delivery.manage')<a class="card stat" href="{{ route('delivery.index') }}"><div class="label">{{ __('Orders waiting for DO') }}</div><div class="value">{{ $toDeliver->count() }}</div></a>@endcan
  @can('invoices.manage')<a class="card stat" href="{{ route('invoices.index') }}"><div class="label">{{ __('Delivered, not yet invoiced') }}</div><div class="value">{{ $toInvoice }}</div></a>@endcan
  @can('customers.view')<a class="card stat" href="{{ route('warranty.index') }}"><div class="label">{{ __('Warranty ending in 90 days') }}</div><div class="value">{{ $warrantySoon }}</div></a>@endcan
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
