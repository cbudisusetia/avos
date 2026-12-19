<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $inv->number }}</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap">
<link rel="stylesheet" href="{{ asset('css/print.css') }}">
</head><body>
<div class="noprint"><button type="button" data-print>Print / Save as PDF</button></div>
<div class="sheet">
  @include('partials.print-head', ['title' => $inv->isProforma() ? 'PROFORMA INVOICE' : 'INVOICE', 'number' => $inv->number, 'date' => $inv->date])
  <div class="meta">
    <div class="box"><h4>Bill to</h4><strong>{{ $inv->bill_to['name'] ?? $inv->customer->name }}</strong><div>{!! nl2br(e($inv->bill_to['address'] ?? $inv->bill_to['tax_address'] ?? '')) !!}</div>@if(! empty($inv->bill_to['npwp']))<div>NPWP: {{ $inv->bill_to['npwp'] }}</div>@endif</div>
    <div class="box"><h4>Reference</h4><div>Customer PO: <strong>{{ $inv->salesOrder?->customer_po_no }}</strong></div>@if($inv->project)<div>Project: {{ $inv->project->code }}</div>@endif @if($inv->deliveryOrder)<div>DO: {{ $inv->deliveryOrder->number }}</div>@endif<div>Due date: <strong>{{ $inv->due_date->format('d F Y') }}</strong></div></div>
  </div>
  <table>
    <thead><tr><th>No</th><th>Part number</th><th>Description</th><th class="num">Qty</th><th>UOM</th><th class="num">Unit price</th><th class="num">Amount</th></tr></thead>
    <tbody>@foreach($inv->lines as $i => $l)<tr><td>{{ $i + 1 }}</td><td>{{ $l->part_no }}</td><td>{{ $l->description }}@if($l->discount_amount > 0)<div><em>Discount {{ idr($l->discount_amount) }}</em></div>@endif</td><td class="num">{{ qty($l->qty) }}</td><td>{{ $l->uom }}</td><td class="num">{{ idr($l->unit_price, false) }}</td><td class="num">{{ idr($l->line_total, false) }}</td></tr>@endforeach</tbody>
  </table>
  <table class="totals">
    <tr><td>Subtotal</td><td class="num">{{ idr($inv->subtotal_product + $inv->subtotal_service) }}</td></tr>
    @if($inv->discount_amount > 0)<tr><td>Discount</td><td class="num">- {{ idr($inv->discount_amount) }}</td></tr>@endif
    @if($inv->dp_deduction > 0)<tr><td>Less down payment</td><td class="num">- {{ idr($inv->dp_deduction) }}</td></tr>@endif
    <tr><td>DPP</td><td class="num">{{ idr($inv->dpp) }}</td></tr>
    <tr><td>PPN {{ +$inv->ppn_rate }}%</td><td class="num">{{ idr($inv->ppn) }}</td></tr>
    <tr><td>Grand total</td><td class="num">{{ idr($inv->total) }}</td></tr>
  </table>
  <div class="box" style="margin-top:12px"><h4>Payment</h4>
    <div>Please transfer to {{ \App\Models\Setting::get('bank_name') }} {{ \App\Models\Setting::get('bank_account_no') }} a/n {{ \App\Models\Setting::get('bank_account_name') }}.</div>
    @if($inv->pph23 > 0 || $inv->pph22 > 0)<div>Tax withheld by customer (please send bukti potong): @if($inv->pph23 > 0) PPh 23 {{ idr($inv->pph23) }} @endif @if($inv->pph22 > 0) PPh 22 {{ idr($inv->pph22) }} @endif</div>@endif
    @if($inv->ppn_collected_by_customer > 0)<div>PPN collected and paid by customer (WAPU): {{ idr($inv->ppn_collected_by_customer) }}</div>@endif
    <div>Amount to pay: <strong>{{ idr($inv->expected_payment) }}</strong></div>
  </div>
  <div class="sign"><div>{{ config('avos.company.name') }}@if($inv->meterai_needed)<div class="muted" style="margin-top:20px;font-size:10px">[meterai]</div>@endif<div class="line">Authorized signature</div></div></div>
</div>
<script src="{{ asset('js/avos.js') }}"></script>
</body></html>
