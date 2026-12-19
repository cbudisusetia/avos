@extends('layouts.app')
@section('title', $po->number ?? __('Draft PO'))
@section('content')
@php $u = auth()->user(); @endphp
<div class="page-head">
  <div class="grow">
    <h1>{{ $po->number ?? __('Draft #:id', ['id' => $po->id]) }} @include('partials.po-status', ['status' => $po->status]) @if($po->is_drop_ship)<span class="badge">{{ __('Drop ship') }}</span>@endif</h1>
    <div class="sub">{{ $po->supplier->name }} · {{ $po->date->format('d M Y') }} @if($po->supplier_quote_no) · {{ __('Quote') }} {{ $po->supplier_quote_no }} @endif</div>
  </div>
  <div class="actions">
    @if(in_array($po->status, ['draft', 'rejected']))
      <a class="btn" href="{{ route('purchase-orders.edit', $po) }}">{{ __('Edit') }}</a>
      @if($po->status === 'draft')<form method="POST" action="{{ route('purchase-orders.submit', $po) }}" class="inline">@csrf<button class="btn primary">{{ __('Submit') }}</button></form>@endif
    @endif
    @if($po->status === 'pending_approval' && $u->canDo('approvals.decide'))
      <form method="POST" action="{{ route('purchase-orders.approve', $po) }}" class="inline">@csrf<button class="btn primary">{{ __('Approve') }}</button></form>
      <details class="panel" style="display:inline-block"><summary>{{ __('Reject') }}</summary>
        <form method="POST" action="{{ route('purchase-orders.reject', $po) }}" class="stack" style="margin-top:8px">@csrf<textarea name="note" required placeholder="{{ __('Reason') }}" aria-label="{{ __('Reason') }}"></textarea><button class="btn small danger">{{ __('Reject') }}</button></form>
      </details>
    @endif
    @if($po->number)<a class="btn" href="{{ route('purchase-orders.print', $po) }}" target="_blank">{{ __('Print / PDF') }}</a>@endif
    @if($po->status === 'approved')<form method="POST" action="{{ route('purchase-orders.sent', $po) }}" class="inline">@csrf<button class="btn">{{ __('Mark as sent') }}</button></form>@endif
    @if(in_array($po->status, ['approved', 'sent', 'partial']) && ! $po->is_drop_ship && $u->canDo('stock.receive'))<a class="btn primary" href="{{ route('receiving.create', $po) }}">{{ __('Receive goods') }}</a>@endif
  </div>
</div>

@if($po->status === 'pending_approval')<div class="alert info">{{ __('Waiting for superuser approval. The PO number is given on approval.') }}</div>@endif

<div class="grid grid-3" style="margin-bottom:16px">
  <div class="card stat"><div class="label">{{ __('Subtotal') }}</div><div class="value" style="font-size:20px">{{ idr($po->subtotal) }}</div></div>
  <div class="card stat"><div class="label">PPN</div><div class="value" style="font-size:20px">{{ idr($po->ppn) }}</div></div>
  <div class="card stat"><div class="label">{{ __('Total') }}</div><div class="value" style="font-size:20px">{{ idr($po->total) }}</div></div>
</div>

<div class="card" style="margin-bottom:16px">
  <div class="card-head"><h2>{{ __('Lines') }}</h2></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Received') }}</th><th class="num">{{ __('Unit cost') }}</th><th class="num">{{ __('Total') }}</th><th>ETA</th></tr></thead>
    <tbody>
    @foreach($po->lines as $line)
      <tr>
        <td class="mono"><a href="{{ route('products.show', $line->product) }}">{{ $line->product->part_no }}</a> @if($line->product->needs_review)<span class="badge amber">{{ __('to check') }}</span>@endif<div class="muted small">{{ $line->product->brand?->name }}</div></td>
        <td>{{ $line->description }}</td>
        <td class="num">{{ qty($line->qty) }} {{ $line->uom }}</td>
        <td class="num">{{ qty($line->qty_received) }}</td>
        <td class="num">{{ idr($line->unit_cost) }}</td>
        <td class="num">{{ idr($line->line_total) }}</td>
        <td style="min-width:240px">
          <span class="badge {{ $line->availability === 'indent' ? 'amber' : '' }}">{{ $line->availability === 'indent' ? __('Indent') : __('Ready') }}</span>
          <strong>{{ $line->eta?->format('d M Y') ?? '-' }}</strong>
          @if($line->eta && $line->qtyOutstanding() > 0 && $line->eta->isPast() && ! $line->eta->isToday())<span class="badge red">{{ __('overdue') }}</span>@endif
          @if($line->qtyOutstanding() > 0 && ! in_array($po->status, ['cancelled', 'draft']))
          <details style="margin-top:6px"><summary class="small">{{ __('Change ETA') }} @if($line->etaChanges->count())({{ __(':n changes', ['n' => $line->etaChanges->count()]) }})@endif</summary>
            <form method="POST" action="{{ route('purchase-orders.eta', [$po, $line]) }}" class="stack" style="gap:6px;margin-top:6px">@csrf @method('PUT')
              <input type="date" name="eta" value="{{ $line->eta?->toDateString() }}" aria-label="ETA">
              <input type="text" name="reason" placeholder="{{ __('Reason, e.g. supplier email') }}" aria-label="{{ __('Reason') }}">
              <button class="btn small">{{ __('Save') }}</button>
            </form>
            @foreach($line->etaChanges as $ch)
              <div class="muted small">{{ $ch->created_at->format('d M H:i') }} · {{ $ch->user?->name }}: {{ $ch->old_eta?->format('d M') ?? '-' }} → {{ $ch->new_eta?->format('d M') ?? '-' }} {{ $ch->reason }}</div>
            @endforeach
          </details>
          @endif
        </td>
      </tr>
    @endforeach
    </tbody>
  </table></div>
</div>

<div class="grid grid-2">
  <div class="stack">
    <div class="card"><div class="card-head"><h2>{{ __('Details') }}</h2></div><div class="card-body"><dl class="props">
      <dt>{{ __('Payment term') }}</dt><dd>{{ __('Net :d days', ['d' => $po->payment_term_days]) }} {{ $po->payment_terms_text }}</dd>
      @if($po->dp_amount > 0)<dt>{{ __('DP to supplier') }}</dt><dd>{{ idr($po->dp_amount) }}</dd>@endif
      <dt>{{ __('Deliver to') }}</dt><dd>@if($po->is_drop_ship){{ $po->ship_to['name'] ?? '' }}<div class="small">{{ $po->ship_to['address'] ?? '' }}</div><div class="muted small">{{ $po->ship_to['pic'] ?? '' }}</div>@else{{ $po->warehouse?->name ?? '-' }}@endif</dd>
      @if($po->project)<dt>{{ __('Project') }}</dt><dd>{{ $po->project->code }} · {{ $po->project->name }}</dd>@endif
      <dt>{{ __('Created by') }}</dt><dd>{{ $po->creator?->name }}</dd>
      @if($po->approver)<dt>{{ __('Approved by') }}</dt><dd>{{ $po->approver->name }} · {{ $po->approved_at->format('d M Y H:i') }}</dd>@endif
      @if($po->notes)<dt>{{ __('Notes') }}</dt><dd>{!! nl2br(e($po->notes)) !!}</dd>@endif
    </dl></div></div>
    <div class="card"><div class="card-head"><h2>{{ __('Goods received') }}</h2></div>
      @forelse($po->receipts as $r)
        <div class="card-body" style="border-bottom:1px solid var(--border)">
          <strong>{{ $r->date->format('d M Y') }}</strong> · {{ $r->receiver?->name }} @if($r->supplier_do_no)· {{ __('Supplier DO') }} {{ $r->supplier_do_no }}@endif
          @foreach($r->lines as $rl)<div class="small"><span class="mono">{{ $rl->product->part_no }}</span> × {{ qty($rl->qty) }}</div>@endforeach
        </div>
      @empty
        <div class="empty">{{ __('Nothing received yet.') }}</div>
      @endforelse
    </div>
  </div>
  <div class="card"><div class="card-head"><h2>{{ __('Supplier invoices') }}</h2></div>
    @foreach($po->supplierInvoices as $si)
      <div class="card-body" style="border-bottom:1px solid var(--border)">
        <strong class="mono">{{ $si->number }}</strong> · {{ $si->date->format('d M Y') }} · {{ __('due') }} {{ $si->due_date->format('d M Y') }}
        <span class="badge {{ $si->status === 'paid' ? 'green' : ($si->due_date->isPast() ? 'red' : 'amber') }}">{{ __(ucfirst($si->status)) }}</span>
        <div class="small">{{ __('Total') }} {{ idr($si->total) }} @if($si->dp_deducted > 0)· DP {{ idr($si->dp_deducted) }}@endif · {{ __('Paid') }} {{ idr($si->paid_amount) }}</div>
        @if($si->status !== 'paid')
        <details style="margin-top:6px"><summary class="small">{{ __('Record payment') }}</summary>
          <form method="POST" action="{{ route('supplier-invoices.pay', $si) }}" class="filters" style="margin-top:6px">@csrf
            <input type="date" name="date" value="{{ now()->toDateString() }}" aria-label="{{ __('Date') }}" required>
            <input type="number" step="0.01" name="amount" value="{{ $si->total - $si->dp_deducted - $si->paid_amount }}" aria-label="{{ __('Amount') }}" required style="width:160px">
            <input type="text" name="reference" placeholder="{{ __('Bank ref.') }}" aria-label="{{ __('Bank ref.') }}" style="width:140px">
            <button class="btn small">{{ __('Save') }}</button>
          </form>
        </details>
        @endif
      </div>
    @endforeach
    @if(! in_array($po->status, ['draft', 'pending_approval', 'rejected', 'cancelled']))
    <div class="card-body"><details class="panel"><summary>{{ __('Add supplier invoice') }}</summary>
      <form method="POST" action="{{ route('supplier-invoices.store', $po) }}" class="form-grid">@csrf
        <x-field name="number" :label="__('Invoice no.')" required/>
        <x-field name="tax_invoice_no" :label="__('Faktur no.')"/>
        <x-field name="date" type="date" :label="__('Invoice date')" :value="now()->toDateString()" required/>
        <x-field name="due_date" type="date" :label="__('Due date')" :hint="__('Empty = invoice date + :d days', ['d' => $po->payment_term_days])"/>
        <x-field name="subtotal" type="number" step="0.01" :label="__('Subtotal')" :value="+$po->subtotal" required :hint="__('If it differs from the PO, cost follows the supplier invoice.')"/>
        <x-field name="ppn" type="number" step="0.01" label="PPN" :value="+$po->ppn" required/>
        <div class="full"><button class="btn small primary">{{ __('Save') }}</button></div>
      </form>
    </details></div>
    @endif
  </div>
</div>

@if(! in_array($po->status, ['cancelled', 'received', 'closed']) && ($u->isSuperuser() || ! $po->number))
<details class="panel" style="margin-top:16px;max-width:520px"><summary>{{ __('Cancel this PO') }}</summary>
  <form method="POST" action="{{ route('purchase-orders.cancel', $po) }}" class="stack">@csrf<textarea name="reason" required placeholder="{{ __('Reason') }}" aria-label="{{ __('Reason') }}"></textarea><button class="btn small danger" data-confirm="{{ __('Cancel this PO?') }}">{{ __('Cancel PO') }}</button></form>
</details>
@endif
@include('partials.notes', ['model' => $po, 'type' => 'purchase_order'])
@endsection
