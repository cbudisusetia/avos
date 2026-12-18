<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $bast->number }}</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap">
<link rel="stylesheet" href="{{ asset('css/print.css') }}">
</head><body>
<div class="noprint"><button type="button" data-print>Print / Save as PDF</button></div>
@php $p = $bast->project; @endphp
<div class="sheet">
  @include('partials.print-head', ['title' => 'BERITA ACARA SERAH TERIMA', 'number' => $bast->number, 'date' => $bast->date])
  <div class="meta">
    <div class="box"><h4>Customer</h4><strong>{{ $p->customer->name }}</strong><div>{{ $bast->site ?? $p->site?->name }}</div></div>
    <div class="box"><h4>Project</h4><strong>{{ $p->code }}</strong><div>{{ $p->name }}</div><div>Customer PO: {{ $bast->salesOrder?->customer_po_no }}</div><div>Type of work: {{ $bast->type_of_work }}</div></div>
  </div>
  <p>The work below has been completed and handed over in good condition and working order.</p>
  <table><thead><tr><th>No</th><th>Scope of work</th><th>Status</th></tr></thead>
    <tbody>@foreach($bast->scope_items ?? [] as $i => $item)<tr><td>{{ $i + 1 }}</td><td>{{ $item }}</td><td>Done</td></tr>@endforeach</tbody></table>
  @if($bast->notes)<div class="box" style="margin-top:12px"><h4>Notes</h4>{!! nl2br(e($bast->notes)) !!}</div>@endif
  <div class="sign" style="display:grid;grid-template-columns:1fr 1fr;gap:40px">
    <div>Received by,<div class="line">{{ $bast->customer_signer_name ?: 'Name' }}</div>{{ $bast->customer_signer_title }}</div>
    <div>Handed over by,<div class="line">{{ $p->pm?->name }}</div>Project Manager, {{ config('avos.company.name') }}</div>
  </div>
</div>
<script src="{{ asset('js/avos.js') }}"></script>
</body></html>
