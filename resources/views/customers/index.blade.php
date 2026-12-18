@extends('layouts.app')
@section('title', __('Customers'))
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ __('Customers') }}</h1></div>
  @can('customers.manage')<div class="actions"><a class="btn primary" href="{{ route('customers.create') }}">{{ __('New customer') }}</a></div>@endcan
</div>
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search name, code, group, NPWP') }}" aria-label="{{ __('Search') }}">
    <select name="status" aria-label="{{ __('Status') }}"><option value="">{{ __('Active') }}</option><option value="all" @selected(request('status') === 'all')>{{ __('All') }}</option></select>
    <button class="btn small">{{ __('Search') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th>{{ __('Group') }}</th><th>{{ __('Terms') }}</th><th>{{ __('Tax') }}</th><th class="num">{{ __('Sites') }}</th></tr></thead>
    <tbody>
    @forelse($customers as $c)
      <tr>
        <td class="mono">{{ $c->code }}</td>
        <td><a href="{{ route('customers.show', $c) }}"><strong>{{ $c->name }}</strong></a> @unless($c->is_active)<span class="badge">{{ __('Inactive') }}</span>@endunless</td>
        <td>{{ $c->customer_group ?? '-' }}</td>
        <td>{{ $c->payment_term_days ? __('Net :d days', ['d' => $c->payment_term_days]) : __('Cash / DP') }}</td>
        <td>@if($c->withholds_pph23)<span class="badge">PPh 23</span>@endif @if($c->is_wapu)<span class="badge amber">WAPU</span>@endif</td>
        <td class="num">{{ $c->sites_count }}</td>
      </tr>
    @empty
      <tr><td colspan="6" class="empty">{{ __('No customers yet.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $customers->links() }}
</div>
@endsection
