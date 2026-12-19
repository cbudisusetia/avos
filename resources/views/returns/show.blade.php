@extends('layouts.app')
@section('title', $ret->number)
@section('content')
@php
  $res = ['restock' => __('Back to stock'), 'rma' => __('RMA (repair / claim)'), 'replace' => __('Replaced from stock'), 'credit' => __('Credit (nota retur)')];
  $results = ['back_to_customer' => __('Repaired, back to customer'), 'swapped' => __('Swapped by principal (new serial)'), 'restock' => __('Back to stock'), 'write_off' => __('Write off')];
@endphp
<div class="page-head"><div class="grow"><h1 class="mono">{{ $ret->number }}</h1>
  <div class="sub">{{ $ret->customer->name }} · {{ $ret->date->format('d M Y') }} · DO <a class="mono" href="{{ route('delivery.show', $ret->deliveryOrder) }}">{{ $ret->deliveryOrder->number }}</a>
    · <span class="badge {{ $ret->status === 'open' ? 'amber' : 'green' }}">{{ $res[$ret->resolution] }}{{ $ret->status === 'open' ? ' · '.__('open') : '' }}</span></div></div>
  <div class="actions"><a class="btn" href="{{ route('returns.print', $ret) }}" target="_blank">{{ __('Print return note') }}</a></div></div>
<div class="card" style="margin-bottom:16px"><div class="card-body"><dl class="props">
  <dt>{{ __('Reason') }}</dt><dd>{!! nl2br(e($ret->reason)) !!}</dd>
  @if($ret->resolution === 'credit')
    @can('invoices.manage')<dt>{{ __('Credit') }}</dt><dd>{{ idr($ret->credit_amount) }} + PPN {{ idr($ret->credit_ppn) }} → <a class="mono" href="{{ route('invoices.show', $ret->invoice) }}">{{ $ret->invoice?->number }}</a></dd>@endcan
  @endif
  <dt>{{ __('Created by') }}</dt><dd>{{ $ret->creator?->name }}</dd>
</dl></div></div>
<div class="card"><div class="card-head"><h2>{{ __('Units') }}</h2></div><div class="table-wrap"><table class="table">
  <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Serial no.') }}</th><th class="num">{{ __('Qty') }}</th><th>{{ __('Condition') }}</th><th>{{ __('Replacement') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
  <tbody>
  @foreach($ret->units as $x)
    <tr>
      <td class="mono">{{ $x->product->part_no }}<div class="muted small">{{ $x->product->name }}</div></td>
      <td class="mono">{{ $x->stockUnit?->serial_no ?? '-' }}</td><td class="num">{{ qty($x->qty) }}</td><td class="small">{{ $x->condition ?? '-' }}</td>
      <td class="mono small">{{ $x->replacement ? ($x->replacement->serial_no ? 'SN '.$x->replacement->serial_no : __('from stock')) : '-' }}</td>
      <td>@if($x->stockUnit)@include('partials.unit-status', ['status' => $x->stockUnit->status])@endif @if($x->result)<div class="small muted">{{ $results[$x->result] }} · {{ $x->resolved_date?->format('d M Y') }}</div>@endif</td>
      <td>
        @if(in_array($ret->resolution, ['rma', 'replace']) && ! $x->result && $x->stockUnit?->status === 'in_service')
          <form method="POST" action="{{ route('returns.resolve', [$ret, $x]) }}" class="stack" style="min-width:220px">@csrf
            <select name="result" required aria-label="{{ __('Result') }}">
              @foreach($results as $k => $label)@if($k !== 'back_to_customer' || $ret->resolution === 'rma')<option value="{{ $k }}">{{ $label }}</option>@endif @endforeach
            </select>
            <input type="text" name="serial_no" placeholder="{{ __('New serial no. (if swapped)') }}" aria-label="{{ __('New serial no.') }}">
            <input type="date" name="resolved_date" value="{{ today()->toDateString() }}" required aria-label="{{ __('Date') }}">
            <button class="btn small">{{ __('Close RMA for this unit') }}</button>
          </form>
        @endif
      </td>
    </tr>
  @endforeach
  </tbody>
</table></div></div>
@include('partials.notes', ['model' => $ret, 'type' => 'return'])
@endsection
