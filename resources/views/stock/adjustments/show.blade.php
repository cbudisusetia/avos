@extends('layouts.app')
@section('title', __('Stock correction #:id', ['id' => $adj->id]))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Stock correction #:id', ['id' => $adj->id]) }}</h1>
  <div class="sub">{{ $adj->date->format('d M Y') }} · {{ $adj->reason }} · {{ $adj->creator?->name }}
    · <span class="badge {{ ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$adj->status] ?? '' }}">{{ __(ucfirst($adj->status)) }}</span>
    @if($adj->approver) · {{ $adj->approver->name }} {{ $adj->approved_at?->format('d M Y H:i') }}@endif</div></div></div>
<div class="card" style="margin-bottom:16px"><div class="table-wrap"><table class="table">
  <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Name') }}</th><th>{{ __('Serial no.') }}</th><th class="num">{{ __('System') }}</th><th class="num">{{ __('Counted') }}</th><th class="num">{{ __('Difference') }}</th>@if($canCost)<th class="num">{{ __('Value') }}</th>@endif</tr></thead>
  <tbody>
  @foreach($adj->lines as $l)
    @php $d = (float) $l->counted_qty - (float) $l->system_qty; @endphp
    <tr><td class="mono"><a href="{{ route('stock.show', $l->product_id) }}">{{ $l->product->part_no }}</a></td><td>{{ $l->product->name }}</td><td class="mono">{{ $l->serial_no ?? '-' }}</td>
      <td class="num">{{ qty($l->system_qty) }}</td><td class="num">{{ qty($l->counted_qty) }}</td>
      <td class="num"><strong style="color:{{ $d < 0 ? '#c62828' : '#2e7d32' }}">{{ $d > 0 ? '+' : '' }}{{ qty($d) }}</strong></td>
      @if($canCost)<td class="num">{{ idr($d * $l->unit_cost) }}</td>@endif</tr>
  @endforeach
  </tbody>
  @if($canCost)<tfoot><tr><td colspan="6" class="num"><strong>{{ __('Total') }}</strong></td><td class="num"><strong>{{ idr($adj->lines->sum(fn ($l) => ((float) $l->counted_qty - (float) $l->system_qty) * (float) $l->unit_cost)) }}</strong></td></tr></tfoot>@endif
</table></div></div>
@if($adj->status === 'pending')
  @can('approvals.decide')
  <div class="card" style="margin-bottom:16px"><div class="card-body">
    <form method="POST" action="{{ route('stock-adjustments.decide', $adj) }}" class="filters">@csrf
      <label class="grow">{{ __('Note') }}<input type="text" name="note" style="width:100%"></label>
      <button class="btn primary" name="decision" value="approve" data-confirm="{{ __('Approve and change the stock now?') }}">{{ __('Approve') }}</button>
      <button class="btn danger" name="decision" value="reject">{{ __('Reject') }}</button>
    </form>
  </div></div>
  @else
  <div class="alert">{{ __('Waiting for a superuser to approve. Stock has not changed yet.') }}</div>
  @endcan
@endif
@if($adj->notes)<div class="card"><div class="card-head"><h2>{{ __('Notes') }}</h2></div><div class="card-body">{!! nl2br(e($adj->notes)) !!}</div></div>@endif
@endsection
