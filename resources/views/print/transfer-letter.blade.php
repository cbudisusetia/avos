@php $s = fn ($k) => \App\Models\Setting::get($k); $place = $s('company_city') ?: 'Jakarta'; @endphp
<div class="sheet">
  @include('partials.print-head', ['title' => 'SURAT PERMOHONAN PEMBAYARAN', 'number' => $inv->number, 'date' => $inv->date])
  <div style="margin-top:14px;line-height:1.6">
    <p>Kepada Yth.<br><strong>{{ $inv->bill_to['name'] ?? $inv->customer->name }}</strong><br>{!! nl2br(e($inv->bill_to['address'] ?? $inv->bill_to['tax_address'] ?? '')) !!}</p>
    <p>Perihal: <strong>Permohonan pembayaran invoice {{ $inv->number }}</strong></p>
    <p>Dengan hormat,</p>
    <p>Bersama surat ini kami sampaikan tagihan atas @if($inv->salesOrder)PO {{ $inv->salesOrder->customer_po_no }}@endif @if($inv->project)untuk proyek {{ $inv->project->name }}@endif dengan rincian sebagai berikut:</p>
    <table style="width:70%">
      <tr><td>Nomor invoice</td><td>{{ $inv->number }} ({{ $inv->date->translatedFormat('d F Y') }})</td></tr>
      @if($inv->faktur_no)<tr><td>Nomor faktur pajak</td><td>{{ $inv->faktur_no }}</td></tr>@endif
      <tr><td>Total invoice</td><td class="num">{{ idr($inv->total) }}</td></tr>
      @if($inv->pph23 > 0)<tr><td>PPh 23 dipotong pembeli</td><td class="num">- {{ idr($inv->pph23) }}</td></tr>@endif
      @if($inv->pph22 > 0)<tr><td>PPh 22 dipungut pembeli</td><td class="num">- {{ idr($inv->pph22) }}</td></tr>@endif
      @if($inv->ppn_collected_by_customer > 0)<tr><td>PPN dipungut pembeli (WAPU)</td><td class="num">- {{ idr($inv->ppn_collected_by_customer) }}</td></tr>@endif
      <tr><td><strong>Jumlah yang ditransfer</strong></td><td class="num"><strong>{{ idr($inv->expected_payment) }}</strong></td></tr>
      <tr><td>Jatuh tempo</td><td>{{ $inv->due_date->translatedFormat('d F Y') }}</td></tr>
    </table>
    <p>Mohon pembayaran ditransfer ke rekening berikut:</p>
    <table style="width:70%">
      <tr><td>Bank</td><td><strong>{{ $s('bank_name') }}</strong>@if($s('bank_branch')) · Cabang {{ $s('bank_branch') }}@endif</td></tr>
      <tr><td>Nomor rekening</td><td><strong>{{ $s('bank_account_no') }}</strong></td></tr>
      <tr><td>Atas nama</td><td><strong>{{ $s('bank_account_name') }}</strong></td></tr>
      @if($s('bank_swift'))<tr><td>SWIFT code</td><td>{{ $s('bank_swift') }}</td></tr>@endif
    </table>
    @if($inv->pph23 > 0 || $inv->pph22 > 0)<p>Mohon bukti potong PPh dapat dikirimkan kepada kami setelah pembayaran.</p>@endif
    <p>Atas perhatian dan kerja samanya kami ucapkan terima kasih.</p>
  </div>
  <div class="sign"><div>{{ $place }}, {{ $inv->date->translatedFormat('d F Y') }}<br>Hormat kami,<br>{{ config('avos.company.name') }}<div class="line">Authorized signature</div></div></div>
</div>
