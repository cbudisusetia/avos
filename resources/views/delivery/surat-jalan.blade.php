<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $do->sj_number }}</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap">
<link rel="stylesheet" href="{{ asset('css/print.css') }}">
</head><body>
<div class="noprint"><button type="button" data-print>Print / Save as PDF</button></div>
<div class="sheet">
  @include('partials.print-head', ['title' => 'SURAT JALAN', 'number' => $do->sj_number, 'date' => $do->sj_date ?? $do->date])
  <div class="meta">
    <div class="box"><h4>Sold to</h4><strong>{{ $do->sold_to['name'] ?? $do->customer->name }}</strong><div>{!! nl2br(e($do->sold_to['address'] ?? $do->sold_to['tax_address'] ?? '')) !!}</div></div>
    <div class="box"><h4>Deliver to</h4>@if($do->deliver_to)<strong>{{ $do->deliver_to['name'] ?? '' }}</strong><div>{!! nl2br(e($do->deliver_to['address'] ?? '')) !!}</div><div>{{ $do->deliver_to['pic'] ?? '' }} {{ $do->deliver_to['phone'] ?? '' }}</div>@else<div>{!! nl2br(e($do->sold_to['address'] ?? $do->sold_to['tax_address'] ?? '')) !!}</div>@endif
      <div style="margin-top:6px">DO: <strong>{{ $do->number }}</strong> · Customer PO: <strong>{{ $do->salesOrder?->customer_po_no }}</strong>@if($do->project) · {{ $do->project->code }}@endif</div>
      @if($do->sj_vehicle || $do->sj_driver)<div>Vehicle: {{ $do->sj_vehicle }} @if($do->sj_driver)· Driver: {{ $do->sj_driver }}@endif</div>@endif</div>
  </div>
  <table>
    <thead><tr><th>No</th><th>Part number</th><th>Description</th><th class="num">Qty</th><th>UOM</th><th>Serial numbers</th></tr></thead>
    <tbody>@foreach($do->lines as $i => $l)<tr><td>{{ $i + 1 }}</td><td>{{ $l->part_no }}</td><td>{{ $l->description }}</td><td class="num">{{ qty($l->qty) }}</td><td>{{ $l->uom }}</td><td style="font-size:10px">{{ $l->units->pluck('serial_no')->filter()->join(', ') }}</td></tr>@endforeach</tbody>
  </table>
  @if($do->notes)<div class="box" style="margin-top:12px"><h4>Notes</h4>{!! nl2br(e($do->notes)) !!}</div>@endif
  <div class="sign" style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:30px">
    <div>Received by,<div class="line">Name / date / stamp</div></div>
    <div>Driver / courier,<div class="line">{{ $do->sj_driver ?: 'Name' }}</div></div>
    <div>Issued by,<div class="line">{{ config('avos.company.name') }}</div></div>
  </div>
</div>
<script src="{{ asset('js/avos.js') }}"></script>
</body></html>
