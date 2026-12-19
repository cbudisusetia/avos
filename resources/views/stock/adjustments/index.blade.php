@extends('layouts.app')
@section('title', __('Stock corrections'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Stock corrections') }}</h1><div class="sub">{{ __('Differences found at a stock count. A superuser approves before stock changes.') }}</div></div>
  @can('stock.adjust')<div class="actions"><a class="btn primary" href="{{ route('stock-adjustments.create') }}">{{ __('New correction') }}</a></div>@endcan</div>
<div class="card"><div class="table-wrap"><table class="table">
  <thead><tr><th>#</th><th>{{ __('Date') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Lines') }}</th><th>{{ __('By') }}</th><th>{{ __('Status') }}</th></tr></thead>
  <tbody>
  @forelse($adjustments as $a)
    <tr><td><a href="{{ route('stock-adjustments.show', $a) }}">#{{ $a->id }}</a></td><td class="nowrap">{{ $a->date->format('d M Y') }}</td><td>{{ $a->reason }}</td>
      <td class="small">@foreach($a->lines->take(4) as $l)<div><span class="mono">{{ $l->product->part_no }}</span> {{ $l->serial_no ? 'SN '.$l->serial_no : '' }} {{ ($d = $l->counted_qty - $l->system_qty) > 0 ? '+' : '' }}{{ qty($d) }}</div>@endforeach @if($a->lines->count() > 4)<div class="muted">+{{ $a->lines->count() - 4 }}</div>@endif</td>
      <td>{{ $a->creator?->name }}</td>
      <td><span class="badge {{ ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$a->status] ?? '' }}">{{ __(ucfirst($a->status)) }}</span></td></tr>
  @empty
    <tr><td colspan="6" class="empty">{{ __('No stock corrections yet.') }}</td></tr>
  @endforelse
  </tbody>
</table></div>{{ $adjustments->links() }}</div>
@endsection
