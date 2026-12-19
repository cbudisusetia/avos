@extends('layouts.app')
@section('title', __('Approvals'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Approvals') }}</h1><div class="sub">{{ __('Everything waiting for a superuser.') }}</div></div></div>
<div class="card" style="margin-bottom:16px"><div class="card-head"><h2>{{ __('Waiting') }}</h2></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Requested') }}</th><th>{{ __('Type') }}</th><th>{{ __('Document') }}</th><th>{{ __('Reason') }}</th><th>{{ __('By') }}</th></tr></thead>
    <tbody>
    @forelse($requests as $r)
      <tr>
        <td class="nowrap small">{{ $r->created_at->format('d M Y H:i') }}</td>
        <td><span class="badge amber">{{ __(\Illuminate\Support\Str::headline($r->type)) }}</span></td>
        <td>@if($r->approvable instanceof \App\Models\PurchaseOrder)<a href="{{ route('purchase-orders.show', $r->approvable) }}">{{ __('Supplier PO draft #:id', ['id' => $r->approvable->id]) }}</a> · {{ $r->approvable->supplier->name }} · {{ idr($r->approvable->total) }}@elseif($r->approvable instanceof \App\Models\Quotation)<a href="{{ route('quotations.show', $r->approvable) }}">{{ __('Quotation draft #:id', ['id' => $r->approvable->id]) }}</a> · {{ $r->approvable->customer->name }} · {{ idr($r->approvable->total) }}@elseif($r->approvable instanceof \App\Models\SalesOrder)<a href="{{ route('orders.show', $r->approvable) }}#cancel">{{ __('Cancel customer PO :po', ['po' => $r->approvable->customer_po_no]) }}</a> · {{ $r->approvable->customer->name }}@elseif($r->approvable instanceof \App\Models\StockAdjustment)<a href="{{ route('stock-adjustments.show', $r->approvable) }}">{{ __('Stock correction #:id', ['id' => $r->approvable->id]) }}</a> · {{ __(':n lines', ['n' => $r->approvable->lines()->count()]) }}@elseif($r->approvable instanceof \App\Models\DeliveryOrder)<a href="{{ route('delivery.show', $r->approvable) }}">{{ __('DO draft #:id', ['id' => $r->approvable->id]) }}</a> · {{ $r->approvable->customer->name }}@else{{ class_basename($r->approvable_type) }} #{{ $r->approvable_id }}@endif</td>
        <td class="small">{{ $r->reason }}</td>
        <td class="small">{{ $r->requester?->name }}</td>
      </tr>
    @empty
      <tr><td colspan="5" class="empty">{{ __('Nothing waiting.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
</div>
<div class="card"><div class="card-head"><h2>{{ __('Recently decided') }}</h2></div>
  <div class="table-wrap"><table class="table"><tbody>
  @forelse($recent as $r)
    <tr><td class="nowrap small">{{ $r->decided_at?->format('d M Y H:i') }}</td><td>{{ __(\Illuminate\Support\Str::headline($r->type)) }}</td><td><span class="badge {{ $r->status === 'approved' ? 'green' : 'red' }}">{{ __(ucfirst($r->status)) }}</span></td><td class="small">{{ $r->decider?->name }} {{ $r->decision_note }}</td></tr>
  @empty
    <tr><td class="empty">{{ __('None yet.') }}</td></tr>
  @endforelse
  </tbody></table></div>
</div>
@endsection
