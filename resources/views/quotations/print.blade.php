<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $q->displayNumber() }}</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap">
<link rel="stylesheet" href="{{ asset('css/print.css') }}">
</head><body>
<div class="noprint"><button type="button" data-print>Print / Save as PDF</button></div>
<div class="sheet">
  @include('partials.print-head', ['title' => 'QUOTATION', 'number' => $q->displayNumber(), 'date' => $q->date])
  <div class="meta">
    <div class="box"><h4>To</h4><strong>{{ $q->customer->name }}</strong>@if($q->attention)<div>Attn. {{ $q->attention }}</div>@endif<div>{!! nl2br(e($q->site?->address ?? ($q->customer->billing_address ?: $q->customer->tax_address))) !!}</div></div>
    <div class="box"><h4>Reference</h4>@if($q->subject)<div><strong>{{ $q->subject }}</strong></div>@endif<div>Valid until: {{ $q->valid_until?->format('d F Y') ?? '-' }}</div><div>Sales: {{ $q->sales?->name }} {{ $q->sales?->email }}</div></div>
  </div>
  <table>
    <thead><tr><th>No</th><th>Brand</th><th>Part number</th><th>Description</th><th class="num">Qty</th><th>UOM</th><th class="num">Unit price</th><th class="num">Amount</th><th>Status</th></tr></thead>
    <tbody>
    @foreach($q->lines as $i => $l)
      <tr><td>{{ $i + 1 }}</td><td>{{ $l->brand }}</td><td>{{ $l->part_no }}</td><td>{{ $l->description }}@if($l->discount_amount > 0)<div><em>Discount {{ idr($l->discount_amount) }}</em></div>@endif</td><td class="num">{{ qty($l->qty) }}</td><td>{{ $l->uom }}</td><td class="num">{{ idr($l->unit_price, false) }}</td><td class="num">{{ idr($l->line_total, false) }}</td><td>{{ $l->availability }}</td></tr>
    @endforeach
    </tbody>
  </table>
  <table class="totals">
    <tr><td>Subtotal</td><td class="num">{{ idr($q->subtotal_product + $q->subtotal_service) }}</td></tr>
    @if($q->discount_amount > 0)<tr><td>Discount</td><td class="num">- {{ idr($q->discount_amount) }}</td></tr>@endif
    <tr><td>PPN {{ \App\Models\Setting::get('ppn_rate') }}%</td><td class="num">{{ idr($q->ppn) }}</td></tr>
    <tr><td>Grand total</td><td class="num">{{ idr($q->total) }}</td></tr>
  </table>
  <div class="box" style="margin-top:12px"><h4>Terms and conditions</h4>
    @foreach($q->paymentTerms as $t)<div>Payment {{ $loop->iteration }}: {{ $t->label }} ({{ +$t->percent }}%)</div>@endforeach
    <div>{!! nl2br(e($q->terms)) !!}</div>
  </div>
  <div class="sign"><div>Best regards,<div class="line">{{ $q->sales?->name }}</div>{{ config('avos.company.name') }}</div></div>
</div>
<script src="{{ asset('js/avos.js') }}"></script>
</body></html>
