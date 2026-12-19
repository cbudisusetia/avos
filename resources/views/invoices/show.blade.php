@extends('layouts.app')
@section('title', $inv->number)
@section('content')
@php $u = auth()->user(); @endphp
<div class="page-head">
  <div class="grow">
    <h1><span class="badge {{ $inv->isProforma() ? '' : 'blue' }}">{{ $inv->isProforma() ? 'PI' : 'INV' }}</span> <span class="mono">{{ $inv->number }}</span> @include('partials.doc-status', ['status' => $inv->isOverdue() ? 'overdue' : $inv->status])</h1>
    <div class="sub">{{ $inv->customer->name }} · {{ $inv->date->format('d M Y') }} · {{ __('Due') }} {{ $inv->due_date->format('d M Y') }} @if($inv->salesOrder)· PO <a class="mono" href="{{ route('orders.show', $inv->salesOrder) }}">{{ $inv->salesOrder->customer_po_no }}</a>@else· {{ __('Imported') }}@endif
      @if($inv->kind === 'down_payment') · <span class="badge">DP</span>@endif @if($inv->proforma) · {{ __('from') }} <a class="mono" href="{{ route('invoices.show', $inv->proforma) }}">{{ $inv->proforma->number }}</a>@endif</div>
  </div>
  <div class="actions">
    <a class="btn" href="{{ route('invoices.print', $inv) }}" target="_blank">{{ __('Print / PDF') }}</a>
    @unless($inv->isProforma())<a class="btn primary" href="{{ route('invoices.pack', $inv) }}">{{ __('Billing documents') }}</a>@endunless
    @if(in_array($inv->status, ['issued', 'partial']) && $u->canDo('payments.manage'))<a class="btn primary" href="{{ route('payments.create', ['customer' => $inv->customer_id]) }}">{{ __('Record payment') }}</a>@endif
    @if($inv->isProforma() && in_array($inv->status, ['issued', 'partial', 'paid']))
      <details class="panel" style="display:inline-block"><summary>{{ __('Make invoice from PI') }}</summary><form method="POST" action="{{ route('invoices.convert', $inv) }}" class="stack" style="margin-top:8px">@csrf
        <input type="date" name="date" value="{{ now()->toDateString() }}" required aria-label="{{ __('Date') }}">
        <label class="check"><input type="hidden" name="issue_faktur" value="0"><input type="checkbox" name="issue_faktur" value="1" @checked($inv->kind !== 'down_payment')> {{ __('Issue faktur pajak') }}</label>
        <button class="btn small primary">{{ __('Issue invoice') }}</button></form></details>
    @endif
    @if(! in_array($inv->status, ['cancelled', 'converted']) && $u->isSuperuser())
      <details class="panel" style="display:inline-block"><summary>{{ __('Cancel') }}</summary><form method="POST" action="{{ route('invoices.cancel', $inv) }}" class="stack" style="margin-top:8px">@csrf<textarea name="reason" required aria-label="{{ __('Reason') }}" placeholder="{{ __('Reason') }}"></textarea><button class="btn small danger">{{ __('Cancel invoice') }}</button></form></details>
    @endif
  </div>
</div>
@if($converted)<div class="alert info">{{ __('Converted to invoice') }} <a class="mono" href="{{ route('invoices.show', $converted) }}">{{ $converted->number }}</a></div>@endif
@if($inv->meterai_needed)<div class="alert info">{{ __('Total above :amt: put a physical meterai on the printed invoice.', ['amt' => idr(\App\Models\Setting::get('meterai_threshold'))]) }}</div>@endif

<div class="grid grid-4" style="margin-bottom:16px">
  <div class="card stat"><div class="label">{{ __('Total incl. PPN') }}</div><div class="value" style="font-size:20px">{{ idr($inv->total) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Expected payment') }}</div><div class="value" style="font-size:20px">{{ idr($inv->expected_payment) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Paid') }}</div><div class="value" style="font-size:20px">{{ idr($inv->paid_amount) }}</div></div>
  @if((float) $inv->credit_amount > 0)<div class="card stat"><div class="label">{{ __('Credit (nota retur)') }}</div><div class="value" style="font-size:20px">{{ idr($inv->credit_amount) }}</div></div>@endif
  <div class="card stat"><div class="label">{{ __('Balance') }}</div><div class="value" style="font-size:20px">{{ idr(max($inv->balance(), 0)) }}</div></div>
</div>

<div class="card" style="margin-bottom:16px"><div class="table-wrap"><table class="table">
  <thead><tr><th>#</th><th>{{ __('Part no.') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit price') }}</th><th class="num">{{ __('Discount') }}</th><th class="num">{{ __('Total') }}</th></tr></thead>
  <tbody>@foreach($inv->lines as $i => $l)<tr><td>{{ $i + 1 }}</td><td class="mono">{{ $l->part_no ?? '-' }}@if($l->item_group === 'service')<div><span class="badge blue">{{ __('Service') }}</span></div>@endif</td><td>{{ $l->description }}</td><td class="num">{{ qty($l->qty) }} {{ $l->uom }}</td><td class="num">{{ idr($l->unit_price) }}</td><td class="num">{{ $l->discount_amount > 0 ? idr($l->discount_amount) : '-' }}</td><td class="num">{{ idr($l->line_total) }}</td></tr>@endforeach</tbody>
</table></div>
<div class="card-body"><dl class="props" style="grid-template-columns:220px 170px;margin-left:auto;width:max-content">
  <dt>{{ __('Products') }}</dt><dd class="right">{{ idr($inv->subtotal_product) }}</dd>
  <dt>{{ __('Services') }}</dt><dd class="right">{{ idr($inv->subtotal_service) }}</dd>
  @if($inv->discount_amount > 0)<dt>{{ __('Discount') }}</dt><dd class="right">- {{ idr($inv->discount_amount) }}</dd>@endif
  @if($inv->dp_deduction > 0)<dt>{{ __('Less down payment') }}</dt><dd class="right">- {{ idr($inv->dp_deduction) }}</dd>@endif
  <dt>DPP</dt><dd class="right">{{ idr($inv->dpp) }}</dd>
  <dt>PPN {{ +$inv->ppn_rate }}%</dt><dd class="right">{{ idr($inv->ppn) }}</dd>
  <dt><strong>{{ __('Total') }}</strong></dt><dd class="right"><strong>{{ idr($inv->total) }}</strong></dd>
  @if($inv->pph23 > 0)<dt>{{ __('PPh 23 withheld by customer') }}</dt><dd class="right">- {{ idr($inv->pph23) }}</dd>@endif
  @if($inv->pph22 > 0)<dt>{{ __('PPh 22 withheld by customer') }}</dt><dd class="right">- {{ idr($inv->pph22) }}</dd>@endif
  @if($inv->ppn_collected_by_customer > 0)<dt>{{ __('PPN paid by customer (WAPU)') }}</dt><dd class="right">- {{ idr($inv->ppn_collected_by_customer) }}</dd>@endif
  <dt><strong>{{ __('Expected payment') }}</strong></dt><dd class="right"><strong>{{ idr($inv->expected_payment) }}</strong></dd>
</dl></div></div>

<div class="grid grid-2">
  <div class="card"><div class="card-head"><h2>{{ __('Payments') }}</h2></div><div class="card-body">
    @forelse($inv->allocations as $a)<div>{{ $a->payment->date->format('d M Y') }} · {{ idr($a->amount) }} @if($a->write_off > 0)<span class="muted small">+ {{ __('write-off') }} {{ idr($a->write_off) }}</span>@endif <span class="muted small">{{ $a->payment->reference }}</span></div>@empty<span class="muted">{{ __('No payments yet.') }}</span>@endforelse
  </div></div>
  @unless($inv->isProforma())
  <div class="card"><div class="card-head"><h2>{{ __('Faktur pajak and bukti potong') }}</h2></div><div class="card-body stack">
    <form method="POST" action="{{ route('invoices.faktur', $inv) }}" class="form-grid">@csrf @method('PUT')
      <x-field name="faktur_no" :label="__('Faktur no.')" :value="$inv->faktur_no"/>
      <x-field name="faktur_date" type="date" :label="__('Faktur date')" :value="$inv->faktur_date?->toDateString()"/>
      <label class="check"><input type="hidden" name="issue_faktur" value="0"><input type="checkbox" name="issue_faktur" value="1" @checked($inv->issue_faktur)> {{ __('Issue faktur pajak (code :c)', ['c' => $inv->faktur_code]) }}</label>
      <div><button class="btn small">{{ __('Save') }}</button></div>
    </form>
    @foreach($inv->withholdings as $w)
      <div style="border-top:1px solid var(--border);padding-top:8px"><strong>{{ strtoupper($w->tax_type) }}</strong> {{ idr($w->amount) }} · @if($w->status === 'received')<span class="badge green">{{ __('Received') }}</span> {{ $w->certificate_no }} {{ $w->certificate_date?->format('d M Y') }}@else<span class="badge amber">{{ __('Awaiting bukti potong') }}</span>
        <form method="POST" action="{{ route('invoices.withholding', [$inv, $w->id]) }}" class="filters" style="margin-top:6px">@csrf @method('PUT')<input type="text" name="certificate_no" placeholder="{{ __('Bukti potong no.') }}" required aria-label="{{ __('Bukti potong no.') }}"><input type="date" name="certificate_date" required aria-label="{{ __('Date') }}"><button class="btn small">{{ __('Save') }}</button></form>@endif</div>
    @endforeach
  </div></div>
  @endunless
</div>
@include('partials.notes', ['model' => $inv, 'type' => 'invoice'])
@endsection
