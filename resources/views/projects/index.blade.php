@extends('layouts.app')
@section('title', __('Projects'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Projects') }}</h1><div class="sub">{{ __('A project is created when a customer PO of kind "project" is saved.') }}</div></div></div>
@php $statuses = ['active' => __('Active'), 'implementation' => __('Implementation'), 'bast_signed' => __('BAST signed'), 'closed' => __('Closed'), 'cancelled' => __('Cancelled')]; @endphp
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Code, name, customer') }}" aria-label="{{ __('Search') }}">
    <select name="status" aria-label="{{ __('Status') }}"><option value="">{{ __('All statuses') }}</option>@foreach($statuses as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select>
    <button class="btn small">{{ __('Search') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Project manager') }}</th><th>{{ __('Status') }}</th><th>{{ __('Est. BAST') }}</th></tr></thead>
    <tbody>
    @forelse($projects as $p)
      <tr>
        <td class="mono"><a href="{{ route('projects.show', $p) }}">{{ $p->code }}</a></td>
        <td>{{ $p->name }}</td>
        <td>{{ $p->customer->name }}@if($p->endUser)<div class="muted small">{{ __('End user') }}: {{ $p->endUser->name }}</div>@endif</td>
        <td class="small">{{ $p->pm?->name ?? '-' }}</td>
        <td><span class="badge {{ in_array($p->status, ['closed', 'bast_signed']) ? 'green' : ($p->status === 'cancelled' ? 'red' : 'blue') }}">{{ $statuses[$p->status] ?? $p->status }}</span></td>
        <td class="nowrap small">{{ $p->est_bast_date?->format('d M Y') ?? '-' }}</td>
      </tr>
    @empty
      <tr><td colspan="6" class="empty">{{ __('No projects yet.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $projects->links() }}
</div>
@endsection
