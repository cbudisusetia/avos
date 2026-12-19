@extends('layouts.app')
@section('title', __('Import #:id', ['id' => $batch->id]))
@section('content')
@php
  $reasons = ['in_opname' => __('Already in the opname'), 'negative' => __('Negative quantity'), 'has_value' => __('Still has a balance value'), 'asset' => __('Company asset'), 'manual' => __('Skipped by user')];
  $tabs = ['pending' => __('To check'), 'imported' => __('Imported'), 'skipped' => __('Skipped')];
  $sum = $rows->sum(fn ($r) => (float) $r->total);
@endphp
<div class="page-head">
  <div class="grow"><h1>{{ __('Opening stock') }} · #{{ $batch->id }}</h1><div class="sub">{{ $batch->source }} · {{ $batch->created_at->format('d M Y H:i') }} · {{ $batch->creator?->name }}</div></div>
  <div class="actions"><a class="btn" href="{{ route('imports.index') }}">{{ __('All imports') }}</a></div>
</div>
<div class="card">
  <div class="card-head"><div class="filters grow">
    @foreach($tabs as $k => $label)
      @php $n = $k === 'skipped' ? ($counts['skipped'] ?? 0) + ($counts['error'] ?? 0) : ($counts[$k] ?? 0); @endphp
      <a class="btn small {{ $tab === $k ? 'primary' : '' }}" href="?tab={{ $k }}">{{ $label }} ({{ $n }})</a>
    @endforeach
  </div></div>
  @if($tab === 'pending' && $rows->count())<form method="POST" action="{{ route('imports.confirm', $batch) }}" id="confirm-form">@csrf</form>@endif
  <div class="table-wrap"><table class="table">
    <thead><tr>
      @if($tab === 'pending')<th><input type="checkbox" data-check-all="rows" checked aria-label="{{ __('All') }}"></th>@endif
      <th>SKU</th><th>{{ __('Description') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit cost') }}</th><th class="num">{{ __('Value') }}</th><th>{{ __('Source') }}</th><th>{{ __('Notes') }}</th><th></th>
    </tr></thead>
    <tbody>
    @forelse($rows as $r)
      @php $d = $r->data ?? []; @endphp
      <tr>
        @if($tab === 'pending')<td><input type="checkbox" name="rows[]" value="{{ $r->id }}" form="confirm-form" checked aria-label="{{ $r->number }}"></td>@endif
        <td class="mono nowrap">{{ $r->number }}</td>
        <td class="small">{{ $d['description'] ?? '' }}@if(empty($d['product_id'])) <span class="badge amber">{{ __('New product') }}</span>@endif</td>
        <td class="num">{{ +($d['qty'] ?? 0) }}</td>
        <td class="num nowrap">{{ isset($d['unit_cost']) ? idr($d['unit_cost']) : '-' }}</td>
        <td class="num nowrap">{{ $r->total !== null ? idr($r->total) : '-' }}</td>
        <td class="small">{{ ($d['source'] ?? '') === 'opname' ? 'Opname' : 'Inventory' }}</td>
        <td class="small">
          @if(! empty($d['debt']))<span class="badge red">{{ __('Must be replaced') }}</span><div class="muted">{{ __('Used spare/backup/borrowed unit: goes to the replacement list, not into stock.') }}</div>@endif
          @if(! empty($d['remark']))<div>{{ $d['remark'] }}</div>@endif
          @if($r->reason)<span class="badge amber">{{ $reasons[$r->reason] ?? $r->reason }}</span>@endif
          @foreach($r->warnings ?? [] as $w)<div style="color:var(--amber)">{{ __($w) }}</div>@endforeach
        </td>
        <td class="nowrap">
          @if($r->status === 'pending')
            <form method="POST" action="{{ route('imports.skip', $r) }}">@csrf<button class="btn small">{{ __('Skip') }}</button></form>
          @elseif($r->status === 'skipped' && ($d['qty'] ?? 0) > 0 && $r->reason !== 'in_opname')
            <form method="POST" action="{{ route('imports.restore', $r) }}">@csrf<button class="btn small">{{ __('Move to check') }}</button></form>
          @endif
        </td>
      </tr>
    @empty
      <tr><td colspan="9" class="empty">{{ __('Nothing here.') }}</td></tr>
    @endforelse
    </tbody>
    @if($rows->count())<tfoot><tr><td colspan="{{ $tab === 'pending' ? 5 : 4 }}" class="num"><strong>{{ __('Total') }}</strong></td><td class="num nowrap"><strong>{{ idr($sum) }}</strong></td><td colspan="3"></td></tr></tfoot>@endif
  </table></div>
  @if($tab === 'pending' && $rows->count())
  <div class="card-body" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;border-top:1px solid var(--border)">
    <label class="small">{{ __('Stock date') }} <input type="date" name="date" form="confirm-form" value="{{ now()->toDateString() }}"></label>
    <button class="btn primary" form="confirm-form">{{ __('Book ticked lines as opening stock') }}</button>
    <span class="muted small">{{ __('Serial numbers are not in the files: units are booked without serial and can be filled in later. Remarks such as "for Elementa" are kept as a note on the units.') }}</span>
  </div>
  @endif
</div>
@endsection
