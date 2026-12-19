@extends('layouts.app')
@section('title', $do->number ?? __('DO'))
@section('content')
@php $u = auth()->user(); @endphp
<div class="page-head">
  <div class="grow">
    <h1 class="mono">{{ $do->number ?? __('Draft #:id', ['id' => $do->id]) }} @include('partials.doc-status', ['status' => $do->status])</h1>
    <div class="sub">{{ $do->customer->name }} · {{ $do->date->format('d M Y') }} · PO @if($u->canDo('orders.manage'))<a class="mono" href="{{ route('orders.show', $do->salesOrder) }}">{{ $do->salesOrder?->customer_po_no }}</a>@else<span class="mono">{{ $do->salesOrder?->customer_po_no }}</span>@endif
      @if($do->project) · <span class="mono">{{ $do->project->code }}</span>@endif @if($do->is_drop_ship) · <span class="badge amber">{{ __('Drop ship') }}</span> {{ $do->purchaseOrder?->supplier?->name }}@endif</div>
  </div>
  <div class="actions">
    @if($do->number)<a class="btn" href="{{ route('delivery.print', $do) }}" target="_blank">{{ __('Print / PDF') }}</a>@endif
    @if($do->number && $do->status !== 'cancelled')
      @if($do->sj_number)<a class="btn" href="{{ route('delivery.sj', $do) }}" target="_blank">{{ __('Surat jalan') }} {{ $do->sj_number }}</a>@endif
      <details class="panel" style="display:inline-block"><summary>{{ $do->sj_number ? __('Edit surat jalan') : __('Surat jalan (optional)') }}</summary>
        <form method="POST" action="{{ route('delivery.sj.store', $do) }}" class="stack" style="margin-top:8px">@csrf
          <input type="date" name="sj_date" value="{{ ($do->sj_date ?? $do->date)->toDateString() }}" required aria-label="{{ __('Date') }}">
          <input type="text" name="sj_vehicle" value="{{ $do->sj_vehicle }}" placeholder="{{ __('Vehicle / courier, plate no.') }}" aria-label="{{ __('Vehicle / courier') }}">
          <input type="text" name="sj_driver" value="{{ $do->sj_driver }}" placeholder="{{ __('Driver') }}" aria-label="{{ __('Driver') }}">
          <button class="btn small">{{ $do->sj_number ? __('Save and print') : __('Make surat jalan') }}</button>
        </form></details>
    @endif
    @if(in_array($do->status, ['issued', 'signed']))<a class="btn" href="{{ route('returns.create', ['delivery' => $do->id]) }}">{{ __('Return / RMA') }}</a>@endif
    @if($do->status === 'pending_approval' && $u->canDo('approvals.decide'))
      <form method="POST" action="{{ route('delivery.approve', $do) }}" class="inline">@csrf<button class="btn primary">{{ __('Approve below cost') }}</button></form>
      <details class="panel" style="display:inline-block"><summary>{{ __('Reject') }}</summary><form method="POST" action="{{ route('delivery.reject', $do) }}" class="stack" style="margin-top:8px">@csrf<textarea name="note" required aria-label="{{ __('Reason') }}" placeholder="{{ __('Reason') }}"></textarea><button class="btn small danger">{{ __('Reject') }}</button></form></details>
    @endif
    @if(in_array($do->status, ['issued', 'signed']) && $u->isSuperuser())
      <details class="panel" style="display:inline-block"><summary>{{ __('Cancel DO') }}</summary><form method="POST" action="{{ route('delivery.cancel', $do) }}" class="stack" style="margin-top:8px">@csrf<textarea name="reason" required aria-label="{{ __('Reason') }}" placeholder="{{ __('Reason') }}"></textarea><button class="btn small danger" data-confirm="{{ __('Cancel this DO? Units go back to stock.') }}">{{ __('Cancel DO') }}</button></form></details>
    @endif
  </div>
</div>
@if($do->status === 'pending_approval')<div class="alert info">{{ __('Selling below cost: waiting for superuser approval. The units are held for this DO.') }}</div>@endif
@if($do->unpaid_override)<div class="alert info">{{ __('Issued before full payment with superuser override.') }}</div>@endif

<div class="card" style="margin-bottom:16px"><div class="table-wrap"><table class="table">
  <thead><tr><th>#</th><th>{{ __('Part no.') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Qty') }}</th><th>{{ __('Serial numbers') }}</th></tr></thead>
  <tbody>@foreach($do->lines as $i => $l)<tr><td>{{ $i + 1 }}</td><td class="mono">{{ $l->part_no ?? '-' }}</td><td>{{ $l->description }}</td><td class="num">{{ qty($l->qty) }} {{ $l->uom }}</td><td class="mono small">{{ $l->units->pluck('serial_no')->filter()->join(', ') ?: '-' }}</td></tr>@endforeach</tbody>
</table></div></div>

<div class="grid grid-2">
  <div class="card"><div class="card-head"><h2>{{ __('Deliver to') }}</h2></div><div class="card-body">
    @if($do->deliver_to)<strong>{{ $do->deliver_to['name'] ?? '' }}</strong><div>{!! nl2br(e($do->deliver_to['address'] ?? '')) !!}</div><div class="muted small">{{ $do->deliver_to['pic'] ?? '' }} {{ $do->deliver_to['phone'] ?? '' }}</div>@else<span class="muted">{{ $do->sold_to['address'] ?? $do->sold_to['tax_address'] ?? '-' }}</span>@endif
    <div class="muted small" style="margin-top:8px">{{ __('Method') }}: {{ $do->method }} {{ $do->courier_ref }}</div>
  </div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Signed DO') }}</h2></div><div class="card-body stack">
    @if($do->status === 'signed')<div>{{ __('Signed') }} {{ $do->signed_date?->format('d M Y') }} · {{ $do->received_by_name }}</div>@endif
    @foreach($do->attachments as $a)<div><a href="{{ route('attachments.show', $a) }}" target="_blank">{{ $a->original_name }}</a></div>@endforeach
    @if(in_array($do->status, ['issued', 'signed']))
    <form method="POST" action="{{ route('delivery.sign', $do) }}" enctype="multipart/form-data" class="form-grid">@csrf
      <x-field name="signed_date" type="date" :label="__('Received on')" :value="$do->signed_date?->toDateString() ?? now()->toDateString()" required/>
      <x-field name="received_by_name" :label="__('Received by')" :value="$do->received_by_name"/>
      <x-field name="file" type="file" class="full" :label="__('Signed DO scan/photo')"/>
      <div><button class="btn small">{{ __('Save') }}</button></div>
    </form>
    @endif
  </div></div>
</div>
@include('partials.notes', ['model' => $do, 'type' => 'delivery'])
@endsection
