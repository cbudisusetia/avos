@extends('layouts.app')
@section('title', __('Quotations'))
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ __('Quotations') }}</h1><div class="sub">{{ __('Every quotation needs approval by a superuser before it goes to the customer.') }}</div></div>
  <div class="actions"><a class="btn primary" href="{{ route('quotations.create') }}">{{ __('New quotation') }}</a></div>
</div>
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Number, subject, customer') }}" aria-label="{{ __('Search') }}">
    <select name="status" aria-label="{{ __('Status') }}"><option value="">{{ __('All statuses') }}</option>@foreach(['draft' => __('Draft'), 'submitted' => __('Waiting approval'), 'approved' => __('Approved'), 'sent' => __('Sent'), 'won' => __('Won'), 'lost' => __('Lost')] as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select>
    <button class="btn small">{{ __('Search') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Status') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Sales') }}</th></tr></thead>
    <tbody>
    @forelse($quotes as $q)
      <tr>
        <td class="mono"><a href="{{ route('quotations.show', $q) }}">{{ $q->displayNumber() }}</a></td>
        <td class="nowrap">{{ $q->date->format('d M Y') }}</td>
        <td>{{ $q->customer->name }}</td>
        <td>{{ $q->subject }}</td>
        <td>@include('partials.doc-status', ['status' => $q->status])</td>
        <td class="num">{{ idr($q->total) }}</td>
        <td class="small">{{ $q->sales?->name }}</td>
      </tr>
    @empty
      <tr><td colspan="7" class="empty">{{ __('No quotations yet.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $quotes->links() }}
</div>
@endsection
