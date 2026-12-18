@extends('layouts.app')
@section('title', __('Suppliers'))
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ __('Suppliers') }}</h1><div class="sub">{{ __('Distributors, partners, master dealers and local shops.') }}</div></div>
  @can('suppliers.manage')<div class="actions"><a class="btn primary" href="{{ route('suppliers.create') }}">{{ __('New supplier') }}</a></div>@endcan
</div>
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search name or code') }}" aria-label="{{ __('Search') }}">
    <select name="status" aria-label="{{ __('Status') }}"><option value="">{{ __('Active') }}</option><option value="all" @selected(request('status') === 'all')>{{ __('All') }}</option></select>
    <button class="btn small">{{ __('Search') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th>{{ __('Type') }}</th><th>{{ __('PIC') }}</th><th>{{ __('Terms') }}</th><th></th></tr></thead>
    <tbody>
    @forelse($suppliers as $s)
      <tr>
        <td class="mono">{{ $s->code }}</td>
        <td><strong>{{ $s->name }}</strong> @unless($s->is_active)<span class="badge">{{ __('Inactive') }}</span>@endunless</td>
        <td>{{ __(ucfirst(str_replace('_', ' ', $s->type))) }}</td>
        <td>{{ $s->pic_name }}<div class="muted small">{{ $s->email }} {{ $s->phone }}</div></td>
        <td>{{ __('Net :d days', ['d' => $s->payment_term_days]) }}</td>
        <td class="right">@can('suppliers.manage')<a class="btn small" href="{{ route('suppliers.edit', $s) }}">{{ __('Edit') }}</a>@endcan</td>
      </tr>
    @empty
      <tr><td colspan="6" class="empty">{{ __('No suppliers yet.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $suppliers->links() }}
</div>
@endsection
