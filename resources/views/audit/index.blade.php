@extends('layouts.app')
@section('title', __('Audit log'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Audit log') }}</h1><div class="sub">{{ __('Who changed what, and when. Read-only.') }}</div></div></div>
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET">
    <input type="search" name="event" value="{{ request('event') }}" placeholder="{{ __('Event, e.g. login_failed') }}" aria-label="{{ __('Event') }}">
    <input type="search" name="type" value="{{ request('type') }}" placeholder="{{ __('Record type, e.g. Customer') }}" aria-label="{{ __('Record type') }}">
    <button class="btn small">{{ __('Filter') }}</button>
  </form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('When') }}</th><th>{{ __('User') }}</th><th>{{ __('Event') }}</th><th>{{ __('Record') }}</th><th>{{ __('Changes') }}</th></tr></thead>
    <tbody>
    @forelse($logs as $log)
      <tr>
        <td class="nowrap small">{{ $log->created_at->format('d M Y H:i:s') }}<div class="muted">{{ $log->ip_address }}</div></td>
        <td>{{ $log->user?->name ?? '-' }}</td>
        <td><span class="badge {{ str_contains($log->event, 'fail') || str_contains($log->event, 'lock') ? 'red' : '' }}">{{ $log->event }}</span></td>
        <td class="small">{{ $log->auditable_type ? class_basename($log->auditable_type).' #'.$log->auditable_id : '-' }}</td>
        <td class="small mono" style="max-width:480px">
          @foreach(($log->new_values ?? $log->old_values ?? []) as $k => $v)
            <div><strong>{{ $k }}</strong>: @if(isset($log->old_values[$k]) && $log->new_values)<span class="muted">{{ is_scalar($log->old_values[$k]) ? $log->old_values[$k] : json_encode($log->old_values[$k]) }}</span> → @endif{{ is_scalar($v) || $v === null ? $v : json_encode($v) }}</div>
          @endforeach
          @if($log->note)<div class="muted">{{ $log->note }}</div>@endif
        </td>
      </tr>
    @empty
      <tr><td colspan="5" class="empty">{{ __('No entries.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $logs->links() }}
</div>
@endsection
