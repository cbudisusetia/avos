<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $loan->number }}</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap">
<link rel="stylesheet" href="{{ asset('css/print.css') }}">
</head><body>
<div class="noprint"><button type="button" data-print>Print / Save as PDF</button></div>
<div class="sheet">
  @include('partials.print-head', ['title' => 'DEMO UNIT LOAN FORM', 'number' => $loan->number, 'date' => $loan->loan_date])
  <div class="meta">
    <div class="box"><h4>Borrower</h4><strong>{{ $loan->borrower_company ?: $loan->borrower_name }}</strong>@if($loan->borrower_company)<div>Attn. {{ $loan->borrower_name }}</div>@endif<div>{{ $loan->borrower_phone }}</div></div>
    <div class="box"><h4>Location</h4><div>{!! nl2br(e($loan->location ?? '')) !!}</div>
      <div style="margin-top:6px">Loan period: <strong>{{ $loan->loan_date->format('d M Y') }} – {{ $loan->planned_return_date->format('d M Y') }}</strong></div>
      @if($loan->sales)<div>Sales: {{ $loan->sales->name }}</div>@endif</div>
  </div>
  <table>
    <thead><tr><th>No</th><th>Part number</th><th>Description</th><th class="num">Qty</th><th>Serial number</th><th>Accessories</th></tr></thead>
    <tbody>@foreach($loan->units as $i => $u)<tr><td>{{ $i + 1 }}</td><td>{{ $u->product->part_no }}</td><td>{{ $u->product->name }}</td><td class="num">1</td><td>{{ $u->serial_no }}</td><td>{{ $u->pivot->accessories }}</td></tr>@endforeach</tbody>
  </table>
  @if($loan->purpose)<div class="box" style="margin-top:12px"><h4>Purpose</h4>{!! nl2br(e($loan->purpose)) !!}</div>@endif
  <div class="box" style="margin-top:12px;font-size:11px">The borrower keeps the units above in good condition, uses them only for the stated purpose, and returns them complete by the date above. Loss or damage is charged to the borrower.</div>
  <div class="sign" style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:30px">
    <div>Borrowed by,<div class="line">Name / date / stamp</div></div>
    <div>Handed over by,<div class="line">{{ config('avos.company.name') }}</div></div>
    <div>Returned / checked by,<div class="line">Name / date</div></div>
  </div>
</div>
<script src="{{ asset('js/avos.js') }}"></script>
</body></html>
