@extends('layouts.app')
@section('title', __('Import #:id', ['id' => $batch->id]))
@section('content')
@php
  $reasons = ['cancelled' => __('Cancelled file'), 'superseded' => __('Older revision'), 'exists' => __('Already in AVOS'), 'unnumbered' => __('No PO number'), 'duplicate_file' => __('Same file twice'), 'unreadable' => __('Cannot read'), 'manual' => __('Skipped by user')];
  $tabs = ['pending' => __('To check'), 'imported' => __('Imported'), 'skipped' => __('Skipped')];
@endphp
<div class="page-head">
  <div class="grow"><h1>{{ __('Import #:id', ['id' => $batch->id]) }}</h1><div class="sub">{{ __('Supplier POs from Excel') }} · {{ $batch->created_at->format('d M Y H:i') }} · {{ $batch->creator?->name }}</div></div>
  <div class="actions"><a class="btn" href="{{ route('imports.index') }}">{{ __('All imports') }}</a></div>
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
      <th>{{ __('PO no.') }}</th><th>{{ __('Date') }}</th><th>{{ __('Supplier') }}</th><th>{{ __('File') }}</th><th class="num">{{ __('Lines') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Notes') }}</th>
      @if($tab === 'pending')<th>{{ __('Still open') }}</th>@endif
      <th></th>
    </tr></thead>
    <tbody>
    @forelse($rows as $r)
      @php $d = $r->data ?? []; @endphp
      <tr>
        @if($tab === 'pending')<td><input type="checkbox" name="rows[]" value="{{ $r->id }}" form="confirm-form" @checked(! ($r->warnings)) aria-label="{{ $r->file_name }}"></td>@endif
        <td class="mono nowrap">@if($r->purchase_order_id)<a href="{{ route('purchase-orders.show', $r->purchase_order_id) }}">{{ $r->number ?? '-' }}</a>@else{{ $r->number ?? '-' }}@endif</td>
        <td class="nowrap">{{ $r->date?->format('d M Y') ?? '-' }}</td>
        <td>{{ $r->supplier_name ?? '-' }}</td>
        <td class="small"><a href="{{ route('imports.row', $r) }}">{{ $r->file_name }}</a></td>
        <td class="num">{{ count($d['lines'] ?? []) }}</td>
        <td class="num nowrap">{{ $r->total !== null ? idr($r->total) : '-' }}</td>
        <td class="small">
          @if(! empty($d['is_drop_ship']))<span class="badge blue">{{ __('Drop ship') }}</span>@endif
          @if(! empty($d['is_service']))<span class="badge">{{ __('Service') }}</span>@endif
          @if(($d['revision'] ?? 0) > 0)<span class="badge">Rev {{ $d['revision'] }}</span>@endif
          @if($r->reason)<span class="badge {{ in_array($r->reason, ['unreadable']) ? 'red' : 'amber' }}">{{ $reasons[$r->reason] ?? $r->reason }}</span>@endif
          @foreach($r->warnings ?? [] as $w)<div style="color:var(--amber)">{{ __($w) }}</div>@endforeach
        </td>
        @if($tab === 'pending')<td><input type="checkbox" name="open[]" value="{{ $r->id }}" form="confirm-form" aria-label="{{ __('Still open') }}"></td>@endif
        <td class="nowrap">
          @if(in_array($r->status, ['pending']))
            <form method="POST" action="{{ route('imports.skip', $r) }}">@csrf<button class="btn small">{{ __('Skip') }}</button></form>
          @elseif($r->status === 'skipped' && $r->reason !== 'exists')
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
    <button class="btn primary" form="confirm-form">{{ __('Import ticked POs') }}</button>
    <span class="muted small">{{ __('Rows with a warning are not ticked: open the file to check it first. "Still open" = goods or payment still pending; the PO becomes active with ETA and reminders.') }}</span>
  </div>
  @endif
</div>
@endsection
