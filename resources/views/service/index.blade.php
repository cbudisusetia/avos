@extends('layouts.app')
@section('title', __('Service contracts'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Service contracts') }}</h1><div class="sub">{{ __('Maintenance and support contracts with preventive visits.') }}</div></div>
  <div class="actions"><a class="btn primary" href="{{ route('service.create') }}">{{ __('New contract') }}</a></div></div>
<div class="card"><div class="table-wrap"><table class="table">
  <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Project') }}</th><th>{{ __('Period') }}</th><th>{{ __('Visits') }}</th><th>{{ __('Status') }}</th></tr></thead>
  <tbody>
  @forelse($contracts as $c)
    <tr><td><a href="{{ route('service.show', $c) }}">{{ $c->name }}</a></td><td>{{ $c->customer->name }}</td><td class="mono small">{{ $c->project?->code ?? '-' }}</td>
      <td class="nowrap small">{{ $c->start_date->format('d M Y') }} – {{ $c->end_date->format('d M Y') }}</td><td>{{ $c->visits_done }}/{{ $c->visits_count }}</td>
      <td><span class="badge {{ $c->status === 'active' ? ($c->end_date->isPast() ? 'red' : 'green') : '' }}">{{ $c->end_date->isPast() ? __('Ended') : __(ucfirst($c->status)) }}</span></td></tr>
  @empty
    <tr><td colspan="6" class="empty">{{ __('No service contracts yet.') }}</td></tr>
  @endforelse
  </tbody>
</table></div>{{ $contracts->links() }}</div>
@endsection
