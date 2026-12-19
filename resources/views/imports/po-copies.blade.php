@extends('layouts.app')
@section('title', __('Import #:id', ['id' => $batch->id]))
@section('content')
@php
  $reasons = ['exists' => __('Already in AVOS'), 'unmatched' => __('No match yet'), 'manual' => __('Skipped by user')];
  $tabs = ['pending' => __('To check'), 'imported' => __('Attached'), 'skipped' => __('Skipped')];
  $rows = $rows->sortBy(fn ($r) => [empty($r->data['targets']) ? 1 : 0, $r->file_name]);
@endphp
<div class="page-head">
  <div class="grow"><h1>{{ __('Import #:id', ['id' => $batch->id]) }}</h1><div class="sub">{{ __('Customer PO copies (PDF / photo)') }} · {{ $batch->created_at->format('d M Y H:i') }} · {{ $batch->creator?->name }}</div></div>
  <div class="actions">
    @if($tab === 'pending' && $rows->count())<form method="POST" action="{{ route('imports.rematch', $batch) }}">@csrf<button class="btn">{{ __('Match again') }}</button></form>@endif
    <a class="btn" href="{{ route('imports.index') }}">{{ __('All imports') }}</a>
  </div>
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
      <th>{{ __('File') }}</th><th>{{ __('Customer PO no.') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Attach to') }}</th><th>{{ __('Notes') }}</th><th></th>
    </tr></thead>
    <tbody>
    @forelse($rows as $r)
      @php $d = $r->data ?? []; $targets = $d['targets'] ?? []; @endphp
      <tr>
        @if($tab === 'pending')<td>@if($targets)<input type="checkbox" name="rows[]" value="{{ $r->id }}" form="confirm-form" checked aria-label="{{ $r->file_name }}">@endif</td>@endif
        <td class="small"><a href="{{ route('imports.row', $r) }}" target="_blank" rel="noopener">{{ $r->file_name }}</a></td>
        <td class="mono nowrap">{{ $r->number ?? '-' }}</td>
        <td>{{ $r->supplier_name ?? '-' }}</td>
        <td class="small">
          @foreach($targets as $t)
            <div>@if($t['type'] === 'order')<a href="{{ route('orders.show', $t['id']) }}">{{ __('Customer PO') }} {{ $t['label'] }}</a>@else<a href="{{ route('invoices.show', $t['id']) }}">{{ __('Invoice') }} {{ $t['label'] }}</a>@endif</div>
          @endforeach
          @if(! $targets && $tab === 'pending')
            <form method="POST" action="{{ route('imports.rematch', $batch) }}" class="inline-form" style="display:flex;gap:6px">@csrf
              <input type="hidden" name="row" value="{{ $r->id }}">
              <input name="po_no" placeholder="{{ __('Type the PO no.') }}" aria-label="{{ __('Customer PO no.') }}" style="width:170px">
              <button class="btn small">{{ __('Find') }}</button>
            </form>
          @endif
        </td>
        <td class="small">
          @if($r->reason)<span class="badge amber">{{ $reasons[$r->reason] ?? $r->reason }}</span>@endif
          @foreach($r->warnings ?? [] as $w)<div style="color:var(--amber)">{{ $w }}</div>@endforeach
        </td>
        <td class="nowrap">
          @if($r->status === 'pending')
            <form method="POST" action="{{ route('imports.skip', $r) }}">@csrf<button class="btn small">{{ __('Skip') }}</button></form>
          @elseif($r->status === 'skipped' && $r->reason !== 'exists')
            <form method="POST" action="{{ route('imports.restore', $r) }}">@csrf<button class="btn small">{{ __('Move to check') }}</button></form>
          @endif
        </td>
      </tr>
    @empty
      <tr><td colspan="7" class="empty">{{ __('Nothing here.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if($tab === 'pending' && $rows->count())
  <div class="card-body" style="display:flex;gap:12px;align-items:center;border-top:1px solid var(--border)">
    <button class="btn primary" form="confirm-form">{{ __('Attach ticked files') }}</button>
    <span class="muted small">{{ __('Files are matched by PO number in the file name or PDF text, to customer POs in AVOS and to imported invoices that name the PO. The copy then appears on the order and in the invoice billing pack. No match yet? Import the invoices first and press "Match again", or type the PO number.') }}</span>
  </div>
  @endif
</div>
@endsection
