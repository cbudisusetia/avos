@php($a = $a ?? null)
@if($a && $a['days'] !== null)
  <span class="badge {{ \App\Services\StockAge::tone($a['days']) }}" title="{{ __('In warehouse since :d', ['d' => $a['oldest']->format('d M Y')]) }}{{ $a['estimated'] ? ' ('.__('estimated from the last supplier PO').')' : '' }}">{{ __(':n days', ['n' => $a['days']]) }}{{ $a['estimated'] ? '*' : '' }}</span>
@else
  <span class="muted">-</span>
@endif
