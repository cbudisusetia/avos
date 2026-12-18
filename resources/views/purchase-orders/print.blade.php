<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $po->number }}</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap">
<style>
  @page { size: A4; margin: 14mm; }
  body { font-family: "DM Sans", Arial, sans-serif; font-size: 11px; color: #111; margin: 0; }
  .sheet { max-width: 190mm; margin: 0 auto; padding: 10mm 0; }
  .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid #0352CC; padding-bottom: 10px; }
  .co { font-weight: 700; font-size: 15px; color: #0B2545; }
  .title { font-size: 20px; font-weight: 700; color: #0352CC; text-align: right; }
  .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin: 14px 0; }
  .box { border: 1px solid #cfd6e0; padding: 8px 10px; border-radius: 4px; }
  .box h4 { margin: 0 0 4px; font-size: 10px; text-transform: uppercase; color: #55606E; letter-spacing: .5px; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #cfd6e0; padding: 5px 6px; vertical-align: top; }
  th { background: #0B2545; color: #fff; font-size: 10px; text-transform: uppercase; }
  .num { text-align: right; white-space: nowrap; }
  .totals { width: 60mm; margin-left: auto; margin-top: 6px; }
  .totals td { border: 0; padding: 3px 6px; }
  .totals tr:last-child td { font-weight: 700; border-top: 2px solid #0B2545; }
  .sign { display: flex; justify-content: flex-end; margin-top: 28px; }
  .sign div { width: 60mm; text-align: center; }
  .sign .line { border-top: 1px solid #111; margin-top: 60px; padding-top: 4px; }
  .noprint { margin: 10px auto; max-width: 190mm; text-align: right; }
  @media print { .noprint { display: none; } .sheet { padding: 0; } }
</style>
</head>
<body>
<div class="noprint"><button type="button" data-print>Print / Save as PDF</button></div>
<div class="sheet">
  <div class="head">
    <div>
      <div class="co">{{ config('avos.company.name') }}</div>
      <div>{{ \App\Models\Setting::get('company_address') }}</div>
      @if(\App\Models\Setting::get('company_npwp'))<div>NPWP: {{ \App\Models\Setting::get('company_npwp') }}</div>@endif
    </div>
    <div><div class="title">PURCHASE ORDER</div><div style="text-align:right;font-weight:700">{{ $po->number }}</div><div style="text-align:right">{{ $po->date->format('d F Y') }}</div></div>
  </div>
  <div class="meta">
    <div class="box"><h4>To</h4><strong>{{ $po->supplier->name }}</strong><div>{!! nl2br(e($po->supplier->address)) !!}</div><div>{{ $po->supplier->pic_name }} {{ $po->supplier->phone }}</div>@if($po->supplier_quote_no)<div>Ref. quotation: {{ $po->supplier_quote_no }}</div>@endif</div>
    <div class="box"><h4>Deliver to</h4>
      @if($po->is_drop_ship)<strong>{{ $po->ship_to['name'] ?? '' }}</strong><div>{!! nl2br(e($po->ship_to['address'] ?? '')) !!}</div><div>{{ $po->ship_to['pic'] ?? '' }}</div><div><em>Drop ship: please deliver with Avitek's DO.</em></div>
      @else<strong>{{ config('avos.company.name') }} · {{ $po->warehouse?->name }}</strong><div>{!! nl2br(e($po->warehouse?->address)) !!}</div>@if($po->warehouse?->pic_name)<div>Attn. {{ $po->warehouse->pic_name }}</div>@endif
      @endif
    </div>
  </div>
  <table>
    <thead><tr><th>No</th><th>Brand</th><th>Part number</th><th>Description</th><th class="num">Qty</th><th>UOM</th><th class="num">Unit price</th><th class="num">Amount</th><th>Ready / ETA</th></tr></thead>
    <tbody>
    @foreach($po->lines as $i => $l)
      <tr><td>{{ $i + 1 }}</td><td>{{ $l->product->brand?->name }}</td><td>{{ $l->product->part_no }}</td><td>{{ $l->description }}</td><td class="num">{{ qty($l->qty) }}</td><td>{{ $l->uom }}</td><td class="num">{{ idr($l->unit_cost, false) }}</td><td class="num">{{ idr($l->line_total, false) }}</td><td>{{ $l->availability === 'indent' ? 'Indent' : 'Ready' }}{{ $l->eta ? ' · '.$l->eta->format('d M Y') : '' }}</td></tr>
    @endforeach
    </tbody>
  </table>
  <table class="totals">
    <tr><td>Subtotal</td><td class="num">{{ idr($po->subtotal) }}</td></tr>
    <tr><td>PPN {{ \App\Models\Setting::get('ppn_rate') }}%</td><td class="num">{{ idr($po->ppn) }}</td></tr>
    <tr><td>Grand total</td><td class="num">{{ idr($po->total) }}</td></tr>
  </table>
  <div class="box" style="margin-top:12px"><h4>Terms</h4>
    <div>Payment: {{ $po->payment_terms_text ?: $po->payment_term_days.' days after invoice' }}</div>
    @if($po->dp_amount > 0)<div>Down payment: {{ idr($po->dp_amount) }}</div>@endif
    <div>Currency: IDR. Please state our PO number on your delivery note and invoice.</div>
    @if($po->notes)<div>{!! nl2br(e($po->notes)) !!}</div>@endif
  </div>
  <div class="sign"><div>Authorised by,<div class="line">{{ $po->approver?->name }}</div>{{ config('avos.company.name') }}</div></div>
</div>
<script src="{{ asset('js/avos.js') }}"></script>
</body>
</html>
