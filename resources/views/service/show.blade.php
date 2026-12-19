@extends('layouts.app')
@section('title', $contract->name)
@section('content')
<div class="page-head"><div class="grow"><h1>{{ $contract->name }}</h1>
  <div class="sub">{{ $contract->customer->name }} @if($contract->project)· <a class="mono" href="{{ route('projects.show', $contract->project) }}">{{ $contract->project->code }}</a>@endif · {{ $contract->start_date->format('d M Y') }} – {{ $contract->end_date->format('d M Y') }}</div></div></div>
<div class="card" style="margin-bottom:16px"><div class="card-head"><h2>{{ __('Preventive visits') }}</h2></div><div class="table-wrap"><table class="table">
  <thead><tr><th>#</th><th>{{ __('Scheduled') }}</th><th>{{ __('Done on') }}</th><th>{{ __('Technician') }}</th><th>{{ __('Report') }}</th><th></th></tr></thead>
  <tbody>
  @forelse($contract->visits as $i => $v)
    <tr>
      <td>{{ $i + 1 }} @include('partials.doc-status', ['status' => $v->status === 'done' ? 'delivered' : 'open'])</td>
      <td><input type="date" form="v{{ $v->id }}" name="scheduled_date" value="{{ $v->scheduled_date->toDateString() }}" required aria-label="{{ __('Scheduled') }}"></td>
      <td><input type="date" form="v{{ $v->id }}" name="done_date" value="{{ $v->done_date?->toDateString() }}" aria-label="{{ __('Done on') }}"></td>
      <td><input type="text" form="v{{ $v->id }}" name="technician" value="{{ $v->technician }}" aria-label="{{ __('Technician') }}"></td>
      <td><textarea form="v{{ $v->id }}" name="report" rows="1" aria-label="{{ __('Report') }}">{{ $v->report }}</textarea></td>
      <td><button class="btn small" form="v{{ $v->id }}">{{ __('Save') }}</button></td>
    </tr>
  @empty
    <tr><td colspan="6" class="empty">{{ __('No visits planned.') }}</td></tr>
  @endforelse
  </tbody>
</table></div></div>
@foreach($contract->visits as $v)<form id="v{{ $v->id }}" method="POST" action="{{ route('service.visit', [$contract, $v]) }}">@csrf @method('PUT')</form>@endforeach
@if($units->isNotEmpty())
<div class="card"><div class="card-head"><h2>{{ __('Units on this project') }}</h2></div><div class="table-wrap"><table class="table">
  <tbody>@foreach($units as $u)<tr><td class="mono">{{ $u->product->part_no }}</td><td class="mono">{{ $u->serial_no }}</td><td class="small">{{ __('Warranty end') }}: {{ $u->warranty_end?->format('d M Y') ?? '-' }}</td></tr>@endforeach</tbody>
</table></div></div>
@endif
@include('partials.notes', ['model' => $contract, 'type' => 'service'])
@endsection
