@extends('layouts.app')
@section('title', $row->file_name)
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ $row->number ?? __('No PO number') }}</h1><div class="sub">{{ $row->file_name }}</div></div>
  <div class="actions"><a class="btn" href="{{ route('imports.show', $row->import_batch_id) }}">{{ __('Back to import') }}</a></div>
</div>
@foreach($row->warnings ?? [] as $w)<div class="alert warning">{{ __($w) }}</div>@endforeach
@if($row->batch->kind === 'customer_invoice')
<div class="grid grid-2">
  <div class="card"><div class="card-body"><dl class="props">
    <dt>{{ __('Date') }}</dt><dd>{{ $row->date?->format('d M Y') ?? '-' }}</dd>
    <dt>{{ __('Document') }}</dt><dd>{{ $d['title'] ?? '-' }}</dd>
    <dt>{{ __('Bill to') }}</dt><dd>{!! nl2br(e(implode("\n", $d['bill_to'] ?? []))) !!}<div class="small">{{ $d['bill_attn'] ?? '' }} {{ $d['bill_contact'] ?? '' }}</div></dd>
    <dt>{{ __('Customer PO') }}</dt><dd>{{ $d['customer_po'] ?? '-' }}</dd>
    <dt>{{ __('Sales') }}</dt><dd>{{ $d['sales_rep'] ?? '-' }}</dd>
  </dl></div></div>
  <div class="card"><div class="card-body"><dl class="props">
    <dt>{{ __('Deliver to') }}</dt><dd>{!! nl2br(e(implode("\n", $d['deliver_to'] ?? []))) !!}<div class="small">{{ $d['deliver_attn'] ?? '' }}</div></dd>
    <dt>{{ __('Payment terms') }}</dt><dd>{{ $d['payment_terms'] ?? '-' }}</dd>
    @if(! empty($d['dp_amount']))<dt>DP {{ +$d['dp_pct'] }}%</dt><dd>{{ idr($d['dp_amount']) }}</dd>@endif
    @if(! empty($d['balance']))<dt>{{ __('Balance to pay') }}</dt><dd>{{ idr($d['balance']) }}</dd>@endif
    <dt>{{ __('Signed by') }}</dt><dd>{{ $d['signer'] ?? '-' }}</dd>
  </dl></div></div>
</div>
@else
<div class="grid grid-2">
  <div class="card"><div class="card-body"><dl class="props">
    <dt>{{ __('Date') }}</dt><dd>{{ $row->date?->format('d M Y') ?? '-' }}</dd>
    <dt>{{ __('Supplier') }}</dt><dd>{{ $d['supplier_name'] ?? '-' }}<div class="muted small">{!! nl2br(e(implode("\n", $d['supplier_address'] ?? []))) !!}</div><div class="small">{{ $d['supplier_attn'] ?? '' }} {{ $d['supplier_contact'] ?? '' }}</div></dd>
    <dt>{{ __('Quote no.') }}</dt><dd>{{ $d['quote_no'] ?? '-' }}</dd>
    <dt>HP Deal ID</dt><dd>{{ $d['deal_id'] ?? '-' }}</dd>
  </dl></div></div>
  <div class="card"><div class="card-body"><dl class="props">
    <dt>{{ __('Deliver to') }}</dt><dd>@if(! empty($d['is_drop_ship']))<span class="badge blue">{{ __('Drop ship') }}</span>@endif {!! nl2br(e(implode("\n", $d['deliver_to'] ?? []))) !!}<div class="small">{{ $d['deliver_attn'] ?? '' }}</div></dd>
    <dt>{{ __('Payment terms') }}</dt><dd>{{ $d['payment_terms'] ?? '-' }}</dd>
    <dt>{{ __('Signed by') }}</dt><dd>{{ $d['signer'] ?? '-' }}</dd>
  </dl></div></div>
</div>
@endif
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit price') }}</th><th class="num">{{ __('Total') }}</th></tr></thead>
    <tbody>
    @foreach($d['lines'] ?? [] as $l)
      <tr><td class="mono">{{ $l['part_no'] ?? '-' }}</td><td class="small">{{ $l['description'] }}</td><td class="num">{{ $l['qty'] }}</td><td class="num">{{ idr($l['unit_cost'] ?? $l['unit_price'] ?? 0) }}</td><td class="num">{{ idr($l['line_total']) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot>
      <tr><td colspan="4" class="num">{{ __('Sub total') }}</td><td class="num">{{ idr($d['subtotal'] ?? 0) }}</td></tr>
      <tr><td colspan="4" class="num">PPN</td><td class="num">{{ idr($d['ppn'] ?? 0) }}</td></tr>
      <tr><td colspan="4" class="num"><strong>{{ __('Grand total') }}</strong></td><td class="num"><strong>{{ idr($d['total'] ?? 0) }}</strong></td></tr>
    </tfoot>
  </table></div>
</div>
@endsection
