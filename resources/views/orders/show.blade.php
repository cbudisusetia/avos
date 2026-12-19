@extends('layouts.app')
@section('title', $order->customer_po_no)
@section('content')
@php $u = auth()->user(); $minMargin = (float) \App\Models\Setting::get('min_margin_pct', 10); $seeCost = $u->canDo('products.cost'); @endphp
<div class="page-head">
  <div class="grow">
    <h1 class="mono">{{ $order->customer_po_no }} @include('partials.doc-status', ['status' => $order->status])</h1>
    <div class="sub">{{ $order->customer->name }}@if($order->endUser) → {{ __('End user') }}: {{ $order->endUser->name }}@endif · {{ $order->customer_po_date->format('d M Y') }} · {{ $order->sales?->name }}
      @if($order->quotation) · <a href="{{ route('quotations.show', $order->quotation) }}">{{ $order->quotation->displayNumber() }}</a>@endif</div>
  </div>
  <div class="actions">
    @if($order->project)<a class="btn" href="{{ route('projects.show', $order->project) }}">{{ __('Project') }} {{ $order->project->code }}</a>@endif
    @if($u->canDo('delivery.manage') && $order->lines->where('item_group', 'product')->contains(fn ($l) => $l->qtyOutstanding() > 0) && $order->status !== 'cancelled')<a class="btn primary" href="{{ route('delivery.create', ['order' => $order->id]) }}">{{ __('Make DO') }}</a>@endif
    @can('invoices.manage')
      <details class="panel" style="display:inline-block"><summary>{{ __('Proforma (PI)') }}</summary>
        <form method="POST" action="{{ route('invoices.proforma', $order) }}" class="stack" style="margin-top:8px">@csrf
          <select name="payment_term_id" aria-label="{{ __('Payment term') }}"><option value="">{{ __('Whole order (100%)') }}</option>@foreach($order->paymentTerms as $t)<option value="{{ $t->id }}">{{ $t->label }} ({{ +$t->percent }}%)</option>@endforeach</select>
          <input type="date" name="date" value="{{ now()->toDateString() }}" required aria-label="{{ __('Date') }}">
          <button class="btn small primary">{{ __('Issue PI') }}</button>
        </form></details>
      <details class="panel" style="display:inline-block"><summary>{{ __('Invoice') }}</summary>
        <form method="POST" action="{{ route('invoices.store', $order) }}" class="stack" style="margin-top:8px">@csrf
          <input type="date" name="date" value="{{ now()->toDateString() }}" required aria-label="{{ __('Date') }}">
          @if($order->customer->invoice_per_do)<select name="delivery_order_id" aria-label="DO"><option value="">{{ __('Everything delivered') }}</option>@foreach($order->deliveryOrders->whereIn('status', ['issued', 'signed']) as $d)<option value="{{ $d->id }}">{{ $d->number }}</option>@endforeach</select>@endif
          @if($u->isSuperuser())<label class="check small"><input type="checkbox" name="allow_partial" value="1"> {{ __('Allow partial invoice') }}</label>@endif
          <button class="btn small primary">{{ __('Issue invoice') }}</button>
        </form></details>
    @endcan
  </div>
</div>
@error('order')<div class="alert error">{{ $message }}</div>@enderror
@if($order->overdue_override)<div class="alert info">{{ __('Saved with superuser override for overdue invoices.') }}</div>@endif

<div class="grid grid-4" style="margin-bottom:16px">
  <div class="card stat"><div class="label">{{ __('Total incl. PPN') }}</div><div class="value" style="font-size:20px">{{ idr($order->total) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Products / services') }}</div><div class="value" style="font-size:15px">{{ idr($order->subtotal_product) }}<br>{{ idr($order->subtotal_service) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Kind') }}</div><div class="value" style="font-size:18px">{{ $order->project ? __('Project') : __('Simple order') }}</div></div>
  @if($seeCost)<div class="card stat"><div class="label">{{ __('Estimated margin') }}</div><div class="value" style="font-size:20px;color:{{ $marginPct < 0 ? 'var(--red)' : ($marginPct < $minMargin ? 'var(--amber)' : 'var(--green)') }}">{{ $marginPct }}%</div></div>@endif
</div>

<div class="card" style="margin-bottom:16px"><div class="card-head"><h2>{{ __('Lines') }}</h2></div><div class="table-wrap"><table class="table">
  <thead><tr><th>#</th><th>{{ __('Part no.') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Delivered') }}</th><th class="num">{{ __('Invoiced') }}</th><th class="num">{{ __('Unit price') }}</th><th class="num">{{ __('Total') }}</th>@if($seeCost)<th class="num">{{ __('Est. cost') }}</th>@endif</tr></thead>
  <tbody>
  @foreach($order->lines as $i => $l)
    <tr>
      <td>{{ $i + 1 }}</td>
      <td class="mono">{{ $l->part_no ?? '-' }}<div class="muted small">{{ $l->brand }}</div>@if($l->item_group === 'service')<span class="badge blue">{{ __('Service') }}</span>@endif</td>
      <td>{{ $l->description }}</td>
      <td class="num">{{ qty($l->qty) }} {{ $l->uom }}</td>
      <td class="num">{{ qty($l->qty_delivered) }}</td>
      <td class="num">{{ qty($l->qty_invoiced) }}</td>
      <td class="num">{{ idr($l->unit_price) }}</td>
      <td class="num">{{ idr($l->line_total) }}</td>
      @if($seeCost)<td class="num">{{ $l->est_unit_cost !== null ? idr($l->est_unit_cost) : '-' }}</td>@endif
    </tr>
  @endforeach
  </tbody>
</table></div></div>

<div class="grid grid-2">
  <div class="card"><div class="card-head"><h2>{{ __('Payment terms') }}</h2></div><div class="card-body">
    @forelse($order->paymentTerms as $t)<div>{{ $t->label }} · {{ +$t->percent }}% · {{ idr($t->amount) }} <span class="muted small">({{ $t->trigger }}{{ $t->offset_days ? ' + '.$t->offset_days.' d' : '' }})</span></div>@empty<span class="muted">-</span>@endforelse
  </div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Files') }}</h2></div><div class="card-body stack">
    @forelse($order->attachments as $a)<div><a href="{{ route('attachments.show', $a) }}" target="_blank">{{ $a->original_name }}</a> <span class="muted small">{{ number_format($a->size / 1024) }} KB · {{ $a->created_at->format('d M Y') }}</span></div>@empty<span class="muted">{{ __('No files yet.') }}</span>@endforelse
    @can('orders.manage')
    <form method="POST" action="{{ route('orders.upload', $order) }}" enctype="multipart/form-data" class="filters">@csrf
      <input type="file" name="file" required aria-label="{{ __('File') }}"><button class="btn small">{{ __('Upload') }}</button>
    </form>
    @endcan
  </div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Delivery orders') }}</h2></div><div class="card-body">
    @forelse($order->deliveryOrders as $d)<div class="mono">@if($u->canDo('delivery.manage'))<a href="{{ route('delivery.show', $d) }}">{{ $d->number ?? '#'.$d->id }}</a>@else{{ $d->number }}@endif @include('partials.doc-status', ['status' => $d->status])</div>@empty<span class="muted">{{ __('No DO yet.') }}</span>@endforelse
  </div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Invoices') }}</h2></div><div class="card-body">
    @forelse($order->invoices as $inv)<div class="mono">{{ $inv->isProforma() ? 'PI' : 'INV' }} @if($u->canDo('invoices.manage'))<a href="{{ route('invoices.show', $inv) }}">{{ $inv->number }}</a>@else{{ $inv->number }}@endif · {{ idr($inv->total) }} @include('partials.doc-status', ['status' => $inv->status])</div>@empty<span class="muted">{{ __('No invoice yet.') }}</span>@endforelse
  </div></div>
</div>
@php $canCancel = $u->canDo('orders.manage') && ! in_array($order->status, ['cancelled', 'invoiced', 'closed'], true); @endphp
@if($order->cancel_status || $canCancel)
<div class="card" id="cancel" style="margin-top:16px"><div class="card-head"><h2>{{ __('Cancel customer PO') }}</h2></div><div class="card-body">
  @if($order->cancel_status === 'pending')
    <div class="alert">{{ __('Cancellation waiting for superuser approval.') }} {{ __('Reason') }}: {{ $order->cancel_reason }}@if($seeCost || $u->canDo('invoices.manage')) · {{ __('Penalty :amt', ['amt' => idr($order->cancel_penalty)]) }}@endif</div>
    @if($u->canDo('approvals.decide'))
    <form method="POST" action="{{ route('orders.cancel.decide', $order) }}" class="filters">@csrf
      <label class="grow">{{ __('Note') }}<input type="text" name="note" style="width:100%"></label>
      <button class="btn danger" name="decision" value="approve" data-confirm="{{ __('Cancel this customer PO now? A penalty invoice is issued if there is a penalty.') }}">{{ __('Approve cancellation') }}</button>
      <button class="btn" name="decision" value="reject">{{ __('Reject') }}</button>
    </form>
    @endif
  @elseif($order->status === 'cancelled')
    <p>{{ __('Cancelled on :d.', ['d' => $order->cancelled_at?->format('d M Y')]) }} {{ $order->cancel_reason }}
      @if($order->penalty_invoice_id) · <a class="mono" href="{{ route('invoices.show', $order->penalty_invoice_id) }}">{{ \App\Models\Invoice::find($order->penalty_invoice_id)?->number }}</a>@endif</p>
    @if($order->purchaseOrders->whereNotIn('status', ['cancelled', 'received'])->isNotEmpty())<p class="muted small">{{ __('Supplier POs for this order stay open: cancel them with the supplier or keep the goods as stock.') }}</p>@endif
  @else
    @if($order->cancel_status === 'rejected')<p class="muted small">{{ __('An earlier cancellation request was rejected.') }}</p>@endif
    @php $sug = app(\App\Services\OrderCancellation::class)->suggest($order); @endphp
    <details><summary>{{ __('Cancel this customer PO') }}</summary>
    <form method="POST" action="{{ route('orders.cancel', $order) }}" class="form-grid" style="margin-top:10px">@csrf
      <x-field name="reason" type="textarea" class="full" :label="__('Reason')" required/>
      <x-field name="penalty" type="number" step="any" min="0" :label="__('Penalty (IDR, before PPN)')" :value="$sug['penalty']" required
        :hint="__(':pct% of undelivered indent items (:base). Change if agreed otherwise; 0 = no penalty.', ['pct' => +$sug['pct'], 'base' => idr($sug['base'])])"/>
      <div class="field"><label>&nbsp;</label><x-check name="penalty_ppn" :label="__('Penalty with PPN (check with tax consultant)')" :checked="false"/></div>
      <div class="full"><button class="btn danger">{{ $u->isSuperuser() ? __('Cancel PO now') : __('Request cancellation') }}</button>
        <span class="muted small">{{ __('Reserved stock is released and open payment terms are cancelled.') }}</span></div>
    </form>
    </details>
  @endif
</div></div>
@endif
@include('partials.notes', ['model' => $order, 'type' => 'order'])
@endsection
