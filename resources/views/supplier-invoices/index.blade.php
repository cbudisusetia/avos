@extends('layouts.app')
@section('title', __('Supplier invoices'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Supplier invoices') }}</h1><div class="sub">{{ __('What Avitek owes suppliers, by due date.') }}</div></div></div>
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <select name="status" aria-label="{{ __('Status') }}"><option value="open">{{ __('Open') }}</option><option value="paid" @selected(request('status') === 'paid')>{{ __('Paid') }}</option></select>
    <button class="btn small">{{ __('Filter') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Due') }}</th><th>{{ __('Supplier') }}</th><th>{{ __('Invoice no.') }}</th><th>{{ __('Supplier PO') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Outstanding') }}</th><th>{{ __('Status') }}</th></tr></thead>
    <tbody>
    @forelse($invoices as $si)
      @php $out = $si->total - $si->dp_deducted - $si->paid_amount; $late = $si->status !== 'paid' && $si->due_date->isPast() && ! $si->due_date->isToday(); @endphp
      <tr>
        <td class="nowrap"><strong>{{ $si->due_date->format('d M Y') }}</strong> @if($late)<span class="badge red">{{ __('overdue') }}</span>@endif</td>
        <td>{{ $si->supplier->name }}</td>
        <td class="mono">{{ $si->number }}</td>
        <td class="mono">@if($si->purchaseOrder)<a href="{{ route('purchase-orders.show', $si->purchaseOrder) }}">{{ $si->purchaseOrder->number }}</a>@endif</td>
        <td class="num">{{ idr($si->total) }}</td>
        <td class="num">{{ idr($out) }}</td>
        <td><span class="badge {{ $si->status === 'paid' ? 'green' : 'amber' }}">{{ __(ucfirst($si->status)) }}</span></td>
      </tr>
    @empty
      <tr><td colspan="7" class="empty">{{ __('No supplier invoices.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $invoices->links() }}
</div>
@endsection
