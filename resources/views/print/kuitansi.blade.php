@php $amount = (float) $inv->total; $place = \App\Models\Setting::get('company_city', 'Jakarta'); @endphp
<div class="sheet">
  @include('partials.print-head', ['title' => 'KUITANSI', 'number' => $inv->number, 'date' => $inv->date])
  <table class="kw" style="margin-top:16px">
    <tr><td style="width:45mm;border:0">Sudah terima dari</td><td style="border:0">: <strong>{{ $inv->bill_to['name'] ?? $inv->customer->name }}</strong></td></tr>
    <tr><td style="border:0">Banyaknya uang</td><td style="border:0">: <em style="font-size:13px;background:#eef3fb;padding:2px 6px;display:inline-block">{{ ucfirst(terbilang($amount)) }} rupiah</em></td></tr>
    <tr><td style="border:0">Untuk pembayaran</td><td style="border:0">: Invoice {{ $inv->number }}@if($inv->salesOrder) · PO {{ $inv->salesOrder->customer_po_no }}@endif @if($inv->project) · {{ $inv->project->name }}@endif
      @if($inv->faktur_no)<div>&nbsp; Faktur pajak {{ $inv->faktur_no }}</div>@endif
      @if($inv->ppn_collected_by_customer > 0)<div>&nbsp; Termasuk PPN {{ idr($inv->ppn) }} dipungut dan disetor oleh pembeli (WAPU)</div>@endif</td></tr>
  </table>
  <div style="display:flex;justify-content:space-between;align-items:flex-end;margin-top:24px">
    <div style="border:2px solid #0B2545;padding:8px 16px;font-size:16px;font-weight:700">Rp {{ idr($amount, false) }},-</div>
    <div class="sign" style="margin-top:0"><div>{{ $place }}, {{ $inv->date->translatedFormat('d F Y') }}<br>{{ config('avos.company.name') }}
      @if($amount > (float) \App\Models\Setting::get('meterai_threshold', 5000000))<div class="muted" style="margin-top:14px;font-size:10px">[meterai]</div>@endif
      <div class="line">Authorized signature</div></div></div>
  </div>
</div>
