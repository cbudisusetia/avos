<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $ret->number }}</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap">
<link rel="stylesheet" href="{{ asset('css/print.css') }}">
</head><body>
<div class="noprint"><button type="button" data-print>Print / Save as PDF</button></div>
<div class="sheet">
  @include('partials.print-head', ['title' => $ret->resolution === 'credit' ? 'NOTA RETUR / RETURN NOTE' : 'RETURN / RMA NOTE', 'number' => $ret->number, 'date' => $ret->date])
  <div class="meta">
    <div class="box"><h4>Customer</h4><strong>{{ $ret->customer->name }}</strong><div>{!! nl2br(e($ret->customer->billing_address ?: $ret->customer->tax_address)) !!}</div>@if($ret->customer->npwp)<div>NPWP: {{ $ret->customer->npwp }}</div>@endif</div>
    <div class="box"><h4>Reference</h4><div>DO: <strong>{{ $ret->deliveryOrder->number }}</strong> ({{ $ret->deliveryOrder->date->format('d M Y') }})</div>
      @if($ret->invoice)<div>Invoice: <strong>{{ $ret->invoice->number }}</strong>@if($ret->invoice->faktur_no) · Faktur {{ $ret->invoice->faktur_no }}@endif</div>@endif
      <div style="margin-top:6px">Reason: {{ $ret->reason }}</div></div>
  </div>
  <table>
    <thead><tr><th>No</th><th>Part number</th><th>Description</th><th class="num">Qty</th><th>Serial number</th><th>Condition</th></tr></thead>
    <tbody>@foreach($ret->units as $i => $x)<tr><td>{{ $i + 1 }}</td><td>{{ $x->product->part_no }}</td><td>{{ $x->product->name }}</td><td class="num">{{ qty($x->qty) }}</td><td>{{ $x->stockUnit?->serial_no }}</td><td>{{ $x->condition }}</td></tr>@endforeach</tbody>
  </table>
  @if($ret->resolution === 'credit')
    <table style="margin-top:10px;width:50%;margin-left:auto"><tbody>
      <tr><td>Credit (price)</td><td class="num">{{ idr($ret->credit_amount) }}</td></tr>
      <tr><td>PPN</td><td class="num">{{ idr($ret->credit_ppn) }}</td></tr>
      <tr><td><strong>Total credit</strong></td><td class="num"><strong>{{ idr($ret->credit_amount + $ret->credit_ppn) }}</strong></td></tr>
    </tbody></table>
  @endif
  <div class="sign" style="display:grid;grid-template-columns:1fr 1fr;gap:40px">
    <div>Returned by (customer),<div class="line">Name / date / stamp</div></div>
    <div>Received by,<div class="line">{{ config('avos.company.name') }}</div></div>
  </div>
</div>
<script src="{{ asset('js/avos.js') }}"></script>
</body></html>
