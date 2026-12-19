@extends('layouts.app')
@section('title', $loan->number)
@section('content')
@php $open = $loan->units->whereNull('pivot.returned_date'); $late = $open->isNotEmpty() && $loan->planned_return_date->lt(today()); @endphp
<div class="page-head"><div class="grow"><h1 class="mono">{{ $loan->number }}</h1>
  <div class="sub">{{ $loan->borrower_name }}@if($loan->borrower_company) · {{ $loan->borrower_company }}@endif · {{ $loan->loan_date->format('d M Y') }} – {{ $loan->planned_return_date->format('d M Y') }}
    @if($late)<span class="badge red">{{ __('Late :n d', ['n' => (int) $loan->planned_return_date->diffInDays(today())]) }}</span>@elseif($open->isEmpty())<span class="badge green">{{ __('Returned') }}</span>@endif</div></div>
  <div class="actions"><a class="btn" href="{{ route('demo.print', $loan) }}" target="_blank">{{ __('Print loan form') }}</a></div></div>
<div class="grid grid-2" style="margin-bottom:16px">
  <div class="card"><div class="card-head"><h2>{{ __('Borrower') }}</h2></div><div class="card-body"><dl class="props">
    <dt>{{ __('Customer') }}</dt><dd>@if($loan->customer)<a href="{{ route('customers.show', $loan->customer) }}">{{ $loan->customer->name }}</a>@else - @endif</dd>
    <dt>{{ __('Name') }}</dt><dd>{{ $loan->borrower_name }}</dd>
    <dt>{{ __('Phone') }}</dt><dd>{{ $loan->borrower_phone ?? '-' }}</dd>
    <dt>{{ __('Location') }}</dt><dd>{!! nl2br(e($loan->location ?? '-')) !!}</dd>
    <dt>{{ __('Sales') }}</dt><dd>{{ $loan->sales?->name ?? '-' }}</dd>
    <dt>{{ __('Purpose') }}</dt><dd>{!! nl2br(e($loan->purpose ?? '-')) !!}</dd>
  </dl></div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Return date') }}</h2></div><div class="card-body">
    @if($open->isNotEmpty())
    <form method="POST" action="{{ route('demo.extend', $loan) }}" class="filters">@csrf
      <x-field name="planned_return_date" type="date" :label="__('Return by')" :value="$loan->planned_return_date->toDateString()" required/>
      <button class="btn">{{ __('Change date') }}</button>
    </form>
    @else
      <p>{{ __('All units returned on :d.', ['d' => $loan->returned_date?->format('d M Y')]) }}</p>
    @endif
  </div></div>
</div>
<div class="card"><div class="card-head"><h2>{{ __('Units') }}</h2></div>
  <form method="POST" action="{{ route('demo.return', $loan) }}">@csrf
  <div class="table-wrap"><table class="table">
    <thead><tr><th></th><th>{{ __('Part no.') }}</th><th>{{ __('Name') }}</th><th>{{ __('Serial no.') }}</th><th>{{ __('Accessories') }}</th><th>{{ __('Returned') }}</th><th>{{ __('Condition') }}</th></tr></thead>
    <tbody>
    @foreach($loan->units as $u)
      <tr>
        <td>@unless($u->pivot->returned_date)<input type="checkbox" name="return[{{ $u->id }}]" value="1" aria-label="{{ __('Returned') }}">@endunless</td>
        <td class="mono"><a href="{{ route('stock.show', $u->product_id) }}">{{ $u->product->part_no }}</a></td><td>{{ $u->product->name }}</td><td class="mono">{{ $u->serial_no ?? '-' }}</td>
        <td class="small">{{ $u->pivot->accessories ?? '-' }}</td>
        <td class="nowrap">{{ $u->pivot->returned_date ? \Illuminate\Support\Carbon::parse($u->pivot->returned_date)->format('d M Y') : '-' }}</td>
        <td>@if($u->pivot->returned_date){{ $u->pivot->return_condition ?? '-' }}@else<input type="text" name="condition[{{ $u->id }}]" placeholder="{{ __('Good, complete') }}" aria-label="{{ __('Condition') }}">@endif</td>
      </tr>
    @endforeach
    </tbody>
  </table></div>
  @if($open->isNotEmpty())
  <div class="card-body filters" style="border-top:1px solid var(--border,#E3E8F0)">
    <x-field name="returned_date" type="date" :label="__('Returned on')" :value="today()->toDateString()" required/>
    <button class="btn primary">{{ __('Record return of ticked units') }}</button>
  </div>
  @endif
  </form>
</div>
@include('partials.notes', ['model' => $loan, 'type' => 'demo'])
@endsection
