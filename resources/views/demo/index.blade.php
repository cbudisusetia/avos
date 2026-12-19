@extends('layouts.app')
@section('title', __('Demo units'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Demo units') }}</h1><div class="sub">{{ __('Where every demo unit is, who borrowed it and when it comes back.') }}</div></div>
  <div class="actions"><a class="btn primary" href="{{ route('demo.create') }}">{{ __('New loan') }}</a></div></div>
<div class="grid grid-3" style="margin-bottom:16px">
  <div class="card stat"><div class="label">{{ __('Loans out') }}</div><div class="value">{{ $counts['out'] }}</div></div>
  <div class="card stat"><div class="label">{{ __('Late returns') }}</div><div class="value" @if($counts['overdue']) style="color:var(--red,#c62828)" @endif>{{ $counts['overdue'] }}</div></div>
  <div class="card stat"><div class="label">{{ __('Demo units') }}</div><div class="value">{{ $counts['units'] }}</div></div>
</div>
<div class="card">
  <div class="card-head"><div class="filters grow">
    @foreach(['out' => __('On loan'), 'units' => __('Demo pool'), 'done' => __('Returned')] as $k => $label)
      <a class="btn small {{ $tab === $k ? 'primary' : '' }}" href="?tab={{ $k }}">{{ $label }}</a>
    @endforeach
  </div></div>
  @if($tab !== 'units')
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('No.') }}</th><th>{{ __('Borrower') }}</th><th>{{ __('Units') }}</th><th>{{ __('Location') }}</th><th>{{ __('Sales') }}</th><th>{{ __('Loan date') }}</th><th>{{ $tab === 'out' ? __('Return by') : __('Returned') }}</th></tr></thead>
    <tbody>
    @forelse($loans as $l)
      @php $late = $tab === 'out' && $l->planned_return_date->lt(today()); @endphp
      <tr>
        <td class="mono nowrap"><a href="{{ route('demo.show', $l) }}">{{ $l->number }}</a></td>
        <td>{{ $l->borrower_name }}@if($l->borrower_company)<div class="muted small">{{ $l->borrower_company }}</div>@endif</td>
        <td class="small">@foreach($l->units as $u)<div><span class="mono">{{ $u->product->part_no }}</span> {{ $u->serial_no ? 'SN '.$u->serial_no : '' }} @if($u->pivot->returned_date)<span class="badge green">{{ __('Back') }}</span>@endif</div>@endforeach</td>
        <td class="small">{{ \Illuminate\Support\Str::limit($l->location, 60) ?: '-' }}</td>
        <td>{{ $l->sales?->name ?? '-' }}</td>
        <td class="nowrap">{{ $l->loan_date->format('d M Y') }}</td>
        <td class="nowrap">@if($tab === 'out'){{ $l->planned_return_date->format('d M Y') }} @if($late)<span class="badge red">{{ __('Late :n d', ['n' => (int) $l->planned_return_date->diffInDays(today())]) }}</span>@endif @else{{ $l->returned_date?->format('d M Y') ?? '-' }}@endif</td>
      </tr>
    @empty
      <tr><td colspan="7" class="empty">{{ $tab === 'out' ? __('No units on loan.') : __('No returned loans yet.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>{{ $loans->links() }}
  @else
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Part no.') }}</th><th>{{ __('Name') }}</th><th>{{ __('Serial no.') }}</th><th>{{ __('Status') }}</th><th>{{ __('Where') }}</th><th></th></tr></thead>
    <tbody>
    @forelse($pool as $u)
      @php $loan = $u->loans->first(); @endphp
      <tr>
        <td class="mono">{{ $u->product->part_no }}</td><td>{{ $u->product->name }}</td><td class="mono">{{ $u->serial_no ?? '-' }}</td>
        <td>@include('partials.unit-status', ['status' => $u->status])</td>
        <td class="small">@if($loan)<a class="mono" href="{{ route('demo.show', $loan) }}">{{ $loan->number }}</a> · {{ $loan->borrower_company ?: $loan->borrower_name }} · {{ __('back :d', ['d' => $loan->planned_return_date->format('d M Y')]) }}@else{{ __('Warehouse') }}@endif</td>
        <td class="nowrap">@if($u->status === 'demo')
          <a class="btn small" href="{{ route('demo.create', ['unit' => [$u->id]]) }}">{{ __('Lend') }}</a>
          <form method="POST" action="{{ route('demo.units.release', $u) }}" style="display:inline" data-confirm="{{ __('Return this unit to sellable stock as ex-demo?') }}">@csrf<button class="btn small">{{ __('To sellable stock') }}</button></form>
        @endif</td>
      </tr>
    @empty
      <tr><td colspan="6" class="empty">{{ __('No demo units yet. Add one below from free stock.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  <div class="card-body" style="border-top:1px solid var(--border,#E3E8F0)">
    <form method="POST" action="{{ route('demo.units.mark') }}" class="filters">@csrf
      <label class="grow">{{ __('Set aside units from free stock as demo units') }}
        <select name="units[]" multiple size="6" style="width:100%">
          @foreach($candidates as $c)<option value="{{ $c->id }}">{{ $c->product->part_no }} · {{ $c->product->name }}{{ $c->serial_no ? ' · SN '.$c->serial_no : '' }}</option>@endforeach
        </select>
        <span class="muted small">{{ __('Hold Ctrl to pick several. Demo units are no longer offered for sale until released.') }}</span>
      </label>
      <button class="btn">{{ __('Add to demo pool') }}</button>
    </form>
  </div>
  @endif
</div>
@endsection
