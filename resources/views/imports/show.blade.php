@extends('layouts.app')
@section('title', __('Import #:id', ['id' => $batch->id]))
@section('content')
@php
  $inv = $batch->kind === 'customer_invoice';
  $prj = $batch->kind === 'project';
  $fak = $batch->kind === 'faktur';
  $statusLabels = ['active' => __('Active'), 'implementation' => __('Implementation'), 'bast_signed' => __('BAST signed'), 'closed' => __('Closed')];
  $reasons = ['proforma' => __('Proforma invoice'), 'cancelled' => __('Cancelled file'), 'superseded' => __('Older revision'), 'exists' => __('Already in AVOS'), 'unnumbered' => $inv ? __('No invoice number') : __('No PO number'), 'duplicate_file' => __('Same file twice'), 'unreadable' => __('Cannot read'), 'manual' => __('Skipped by user')];
  $tabs = ['pending' => __('To check'), 'imported' => __('Imported'), 'skipped' => __('Skipped')];
@endphp
<div class="page-head">
  <div class="grow"><h1>{{ __('Import #:id', ['id' => $batch->id]) }}</h1><div class="sub">{{ $fak ? __('Faktur Pajak from Coretax') : ($prj ? __('Running projects from Project Costing files') : ($inv ? __('Customer invoices from Excel') : __('Supplier POs from Excel'))) }} · {{ $batch->created_at->format('d M Y H:i') }} · {{ $batch->creator?->name }}</div></div>
  <div class="actions">@if($fak && ($counts['imported'] ?? 0))<form method="POST" action="{{ route('imports.relink', $batch) }}" style="display:inline" title="{{ __('After importing missing invoices: connect fakturs to them and merge the customers this import created.') }}">@csrf<button class="btn">{{ __('Connect to invoices again') }}</button></form>@endif <a class="btn" href="{{ route('imports.index') }}">{{ __('All imports') }}</a></div>
</div>
<div class="card">
  <div class="card-head"><div class="filters grow">
    @foreach($tabs as $k => $label)
      @php $n = $k === 'skipped' ? ($counts['skipped'] ?? 0) + ($counts['error'] ?? 0) : ($counts[$k] ?? 0); @endphp
      <a class="btn small {{ $tab === $k ? 'primary' : '' }}" href="?tab={{ $k }}">{{ $label }} ({{ $n }})</a>
    @endforeach
  </div></div>
  @if($tab === 'pending' && $rows->count())
  <form method="POST" action="{{ route('imports.confirm', $batch) }}" id="confirm-form">@csrf</form>
  @endif
  <div class="table-wrap"><table class="table">
    <thead><tr>
      @if($tab === 'pending')<th><input type="checkbox" data-check-all="rows" checked aria-label="{{ __('All') }}"></th>@endif
      <th>{{ $fak ? __('Faktur no.') : ($prj ? __('Project') : ($inv ? __('Invoice no.') : __('PO no.'))) }}</th><th>{{ __('Date') }}</th><th>{{ ($inv || $prj || $fak) ? __('Customer') : __('Supplier') }}</th><th>{{ __('File') }}</th><th class="num">{{ __('Lines') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Notes') }}</th>
      @if($tab === 'pending' && ! $prj && ! $fak)<th>{{ $inv ? __('Not paid yet') : __('Still open') }}</th>@endif
      @if($prj)<th>{{ __('Status') }}</th>@endif
      <th></th>
    </tr></thead>
    <tbody>
    @forelse($rows as $r)
      @php $d = $r->data ?? []; $unpaid ??= \App\Services\Import\CustomerInvoiceImporter::unpaidNumbers(); @endphp
      <tr>
        @if($tab === 'pending')<td><input type="checkbox" name="rows[]" value="{{ $r->id }}" form="confirm-form" @checked(! ($r->warnings)) aria-label="{{ $r->file_name }}"></td>@endif
        <td class="{{ $prj ? '' : 'mono nowrap' }}">@if($prj && ! empty($d['project_id']))<a href="{{ route('projects.show', $d['project_id']) }}">{{ $d['account'] ?? $r->number }}</a>@elseif($prj){{ $d['account'] ?? '-' }}@elseif($inv && ! empty($d['invoice_id']))<a href="{{ route('invoices.show', $d['invoice_id']) }}">{{ $r->number }}</a>@elseif($r->purchase_order_id)<a href="{{ route('purchase-orders.show', $r->purchase_order_id) }}">{{ $r->number ?? '-' }}</a>@else{{ $r->number ?? '-' }}@endif</td>
        <td class="nowrap">{{ $r->date?->format('d M Y') ?? '-' }}</td>
        <td>{{ $prj ? ($d['options']['customer'] ?? $r->supplier_name ?? '-') : ($r->supplier_name ?? '-') }}@if($prj && ! empty($d['options']['end_user']))<div class="muted small">{{ __('End user') }}: {{ $d['options']['end_user'] }}</div>@endif</td>
        <td class="small"><a href="{{ route('imports.row', $r) }}">{{ $r->file_name }}</a></td>
        <td class="num">{{ count($d['lines'] ?? []) }}</td>
        <td class="num nowrap">{{ $r->total !== null ? idr($r->total) : '-' }}</td>
        <td class="small">
          @if(! empty($d['is_drop_ship']))<span class="badge blue">{{ __('Drop ship') }}</span>@endif
          @if($fak)<div class="small">NPWP <span class="mono">{{ $d['buyer_npwp'] ?? '-' }}</span> · NITKU <span class="mono">{{ $d['buyer_nitku'] ?? '-' }}</span></div><div class="small muted">{{ $d['buyer_address'] ?? '' }}</div><div class="small">{{ __('Invoice') }}: <span class="mono">{{ $d['invoice_number'] ?? '-' }}</span> @if(! empty($d['customer_name']))· {{ __('AVOS customer') }}: {{ $d['customer_name'] }}@else· <span style="color:var(--amber)">{{ __('new customer') }}</span>@endif @if(! empty($d['is_down_payment']))<span class="badge">DP</span>@endif @if(! empty($d['replacement']))<span class="badge">{{ __('Replacement') }}</span>@endif</div>@endif
          @if($prj && count($d['groups'] ?? []) > 1)<span class="badge">{{ __(':n customer POs', ['n' => count($d['groups'])]) }}</span>@endif
          @if($prj && ! empty($d['invoice_numbers']))<div class="small">{{ __('Invoices') }}: <span class="mono">{{ implode(', ', $d['invoice_numbers']) }}</span></div>@endif
          @if($inv && ! empty($d['dp_amount']))<span class="badge">DP {{ +$d['dp_pct'] }}%</span>@endif
          @if(! empty($d['is_service']))<span class="badge">{{ __('Service') }}</span>@endif
          @if(($d['revision'] ?? 0) > 0)<span class="badge">Rev {{ $d['revision'] }}</span>@endif
          @if($r->reason)<span class="badge {{ in_array($r->reason, ['unreadable']) ? 'red' : 'amber' }}">{{ $reasons[$r->reason] ?? $r->reason }}</span>@endif
          @foreach($r->warnings ?? [] as $w)<div style="color:var(--amber)">{{ __($w) }}</div>@endforeach
        </td>
 @if($prj)<td class="nowrap"><span class="badge blue">{{ $statusLabels[$d['options']['status'] ?? 'active'] ?? '' }}</span> <a class="small" href="{{ route('imports.row', $r) }}">{{ __('Edit') }}</a></td>@endif
        @if($tab === 'pending' && ! $prj && ! $fak)<td><input type="checkbox" name="open[]" value="{{ $r->id }}" form="confirm-form" @checked($inv && in_array($r->number, $unpaid, true)) aria-label="{{ __('Still open') }}"></td>@endif
        <td class="nowrap">
          @if(in_array($r->status, ['pending']))
            <form method="POST" action="{{ route('imports.skip', $r) }}">@csrf<button class="btn small">{{ __('Skip') }}</button></form>
            @if(in_array($batch->kind, ['supplier_po', 'customer_invoice']) && $r->number && in_array($r->number, $taken ?? [], true))
              <form method="POST" action="{{ route('imports.renumber', $r) }}" style="margin-top:6px">@csrf<button class="btn small" title="{{ __('The number was used twice by mistake: keep this document too, with a -B suffix.') }}">{{ __('Keep as -B') }}</button></form>
            @endif
          @elseif($r->status === 'skipped' && ! in_array($r->reason, ['exists', 'proforma']))
            <form method="POST" action="{{ route('imports.restore', $r) }}">@csrf<button class="btn small">{{ __('Move to check') }}</button></form>
          @endif
        </td>
      </tr>
    @empty
      <tr><td colspan="10" class="empty">{{ __('Nothing here.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if($tab === 'pending' && $rows->count())
  <div class="card-body" style="display:flex;gap:12px;align-items:center;border-top:1px solid var(--border)">
    <button class="btn primary" form="confirm-form">{{ $fak ? __('Update ticked customers and invoices') : ($prj ? __('Import ticked projects') : ($inv ? __('Import ticked invoices') : __('Import ticked POs'))) }}</button>
    <span class="muted small">@if($fak){{ __('NPWP, NITKU and tax address are copied from the faktur to the customer (DJP data). The faktur number and date are saved on the invoice in Referensi.') }}@elseif($prj){{ __('Open a file to set the customer per customer PO, the end user, status and payment terms before importing.') }}@elseif($inv){{ __('Rows with a warning are not ticked: open the file to check it first. "Not paid yet" = the invoice becomes an open receivable with due-date reminders; the rest count as paid.') }}@else{{ __('Rows with a warning are not ticked: open the file to check it first. "Still open" = goods or payment still pending; the PO becomes active with ETA and reminders.') }}@endif</span>
  </div>
  @endif
</div>
@endsection
