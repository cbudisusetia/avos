@extends('layouts.app')
@section('title', $q->displayNumber())
@section('content')
@php $u = auth()->user(); $minMargin = (float) \App\Models\Setting::get('min_margin_pct', 10); @endphp
<div class="page-head">
  <div class="grow">
    <h1>{{ $q->number ? $q->displayNumber() : __('Draft quotation #:id', ['id' => $q->id]) }} @include('partials.doc-status', ['status' => $q->status])</h1>
    <div class="sub">{{ $q->customer->name }} · {{ $q->date->format('d M Y') }} · {{ $q->sales?->name }} @if($q->subject) · {{ $q->subject }} @endif</div>
  </div>
  <div class="actions">
    @if(in_array($q->status, ['draft', 'rejected']))<a class="btn" href="{{ route('quotations.edit', $q) }}">{{ __('Edit') }}</a>@endif
    @if($q->status === 'draft')<form method="POST" action="{{ route('quotations.submit', $q) }}" class="inline">@csrf<button class="btn primary">{{ __('Submit for approval') }}</button></form>@endif
    @if($q->status === 'submitted' && $u->canDo('approvals.decide'))
      <form method="POST" action="{{ route('quotations.approve', $q) }}" class="inline">@csrf<button class="btn primary">{{ __('Approve') }}</button></form>
      <details class="panel" style="display:inline-block"><summary>{{ __('Reject') }}</summary><form method="POST" action="{{ route('quotations.reject', $q) }}" class="stack" style="margin-top:8px">@csrf<textarea name="note" required aria-label="{{ __('Reason') }}" placeholder="{{ __('Reason') }}"></textarea><button class="btn small danger">{{ __('Reject') }}</button></form></details>
    @endif
    @if($q->number)
      <a class="btn" href="{{ route('quotations.print', $q) }}" target="_blank">{{ __('Print / PDF') }}</a>
      <a class="btn" href="{{ route('quotations.excel', $q) }}">Excel</a>
    @endif
    @if($q->status === 'approved')<form method="POST" action="{{ route('quotations.sent', $q) }}" class="inline">@csrf<button class="btn">{{ __('Mark as sent') }}</button></form>@endif
    @if(in_array($q->status, ['approved', 'sent', 'rejected']))<form method="POST" action="{{ route('quotations.revise', $q) }}" class="inline">@csrf<button class="btn">{{ __('Make revision') }}</button></form>@endif
    @if(in_array($q->status, ['approved', 'sent']) && $u->canDo('orders.manage'))<a class="btn primary" href="{{ route('orders.create', ['quotation' => $q->id]) }}">{{ __('Customer PO received') }}</a>@endif
  </div>
</div>
@if($q->status === 'submitted')<div class="alert info">{{ __('Waiting for approval by the director or sales manager.') }}</div>@endif
@if($q->status === 'rejected' && $q->approval_note)<div class="alert error">{{ __('Rejected') }}: {{ $q->approval_note }}</div>@endif

<div class="grid grid-4" style="margin-bottom:16px">
  <div class="card stat"><div class="label">{{ __('Total incl. PPN') }}</div><div class="value" style="font-size:20px">{{ idr($q->total) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Products / services') }}</div><div class="value" style="font-size:15px">{{ idr($q->subtotal_product) }}<br>{{ idr($q->subtotal_service) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Cost') }}</div><div class="value" style="font-size:20px">{{ idr($q->cost_total) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Margin') }}</div><div class="value" style="font-size:20px;color:{{ $marginPct < 0 ? 'var(--red)' : ($marginPct < $minMargin ? 'var(--amber)' : 'var(--green)') }}">{{ idr($q->marginTotal()) }} <span style="font-size:14px">({{ $marginPct }}%)</span></div></div>
</div>

<div class="card" style="margin-bottom:16px"><div class="table-wrap"><table class="table">
  <thead><tr><th>#</th><th>{{ __('Part no.') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit price') }}</th><th class="num">{{ __('Discount') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Unit cost') }}</th><th class="num">{{ __('Margin') }}</th><th>{{ __('Availability') }}</th></tr></thead>
  <tbody>
  @foreach($q->lines as $i => $l)
    @php $m = $l->line_total > 0 && $l->unit_cost ? round(($l->line_total - $l->unit_cost * $l->qty) / $l->line_total * 100, 1) : null; @endphp
    <tr>
      <td>{{ $i + 1 }}</td>
      <td class="mono">{{ $l->part_no ?? '-' }}<div class="muted small">{{ $l->brand }}</div>@if($l->item_group === 'service')<span class="badge blue">{{ __('Service') }}</span>@endif</td>
      <td>{{ $l->description }}</td>
      <td class="num">{{ qty($l->qty) }} {{ $l->uom }}</td>
      <td class="num">{{ idr($l->unit_price) }}</td>
      <td class="num">{{ $l->discount_amount > 0 ? idr($l->discount_amount) : '-' }}</td>
      <td class="num">{{ idr($l->line_total) }}</td>
      <td class="num">{{ idr($l->unit_cost) }}<div class="muted small">{{ $l->cost_basis }}</div></td>
      <td class="num" style="color:{{ $m === null ? '' : ($m < 0 ? 'var(--red)' : ($m < $minMargin ? 'var(--amber)' : 'var(--green)')) }}">{{ $m === null ? '-' : $m.'%' }}</td>
      <td class="small">{{ $l->availability }}</td>
    </tr>
  @endforeach
  </tbody>
</table></div></div>

<div class="grid grid-2">
  <div class="card"><div class="card-head"><h2>{{ __('Payment terms') }}</h2></div><div class="card-body">
    @forelse($q->paymentTerms as $t)<div>{{ $t->label }} · {{ +$t->percent }}% · {{ idr($t->amount) }} <span class="muted small">({{ $t->trigger }}{{ $t->offset_days ? ' + '.$t->offset_days.' d' : '' }})</span></div>@empty<span class="muted">-</span>@endforelse
    @if($q->terms)<hr style="border:0;border-top:1px solid var(--border)"><div class="small">{!! nl2br(e($q->terms)) !!}</div>@endif
  </div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Versions and orders') }}</h2></div><div class="card-body">
    @foreach($history as $h)<div><a href="{{ route('quotations.show', $h) }}" class="mono">{{ $h->number ? $h->displayNumber() : __('Draft #:id', ['id' => $h->id]) }}</a> @include('partials.doc-status', ['status' => $h->status])</div>@endforeach
    @foreach($q->salesOrders as $o)<div style="margin-top:8px">{{ __('Customer PO') }}: <a href="{{ route('orders.show', $o) }}">{{ $o->customer_po_no }}</a></div>@endforeach
    @if($q->approver)<div class="muted small" style="margin-top:8px">{{ __('Approved by') }} {{ $q->approver->name }} · {{ $q->approved_at->format('d M Y H:i') }}</div>@endif
  </div></div>
</div>
@include('partials.notes', ['model' => $q, 'type' => 'quotation'])
@endsection
