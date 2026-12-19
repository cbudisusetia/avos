@extends('layouts.app')
@section('title', __('Users & roles'))
@section('content')
<div class="page-head">
  <div class="grow"><h1>{{ __('Users & roles') }}</h1><div class="sub">{{ __('Only superusers can manage users. Every change is logged.') }}</div></div>
  <div class="actions"><a class="btn primary" href="{{ route('users.create') }}">{{ __('New user') }}</a></div>
</div>
<div class="card">
  <div class="card-head"><form class="filters grow" method="GET"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search name, username, email') }}" aria-label="{{ __('Search') }}"><button class="btn small">{{ __('Search') }}</button></form></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Username') }}</th><th>{{ __('Roles') }}</th><th>{{ __('Last sign-in') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
    <tbody>
    @forelse($users as $user)
      <tr>
        <td><strong>{{ $user->name }}</strong><div class="muted small">{{ $user->email }}</div></td>
        <td class="mono">{{ $user->username }}</td>
        <td>@foreach($user->roles as $role)<span class="badge blue">{{ $role->name }}</span> @endforeach</td>
        <td class="small">{{ $user->last_login_at?->format('d M Y H:i') ?? '-' }}</td>
        <td>
          @if(! $user->is_active)<span class="badge">{{ __('Inactive') }}</span>
          @elseif($user->isLocked())<span class="badge red">{{ __('Locked') }}</span>
          @elseif($user->must_change_password)<span class="badge amber">{{ __('Temp. password') }}</span>
          @else<span class="badge green">{{ __('Active') }}</span>@endif
          @if($user->hasTwoFactor())<span class="badge blue">2FA</span>@elseif($user->isSuperuser() && config('avos.require_2fa_superuser'))<span class="badge amber">{{ __('2FA not set up') }}</span>@endif
        </td>
        <td class="right nowrap">
          @if($user->isLocked())
            <form method="POST" action="{{ route('users.unlock', $user) }}" class="inline">@csrf<button class="btn small">{{ __('Unlock') }}</button></form>
          @endif
          @if($user->hasTwoFactor() && auth()->user()->isSuperuser() && auth()->id() !== $user->id)
            <form method="POST" action="{{ route('users.reset-2fa', $user) }}" class="inline">@csrf<button class="btn small" data-confirm="{{ __('Reset two-step sign-in for :name? Only do this if they lost their phone and recovery codes.', ['name' => $user->name]) }}">{{ __('Reset 2FA') }}</button></form>
          @endif
          <form method="POST" action="{{ route('users.reset-password', $user) }}" class="inline">@csrf<button class="btn small" data-confirm="{{ __('Give :name a new temporary password? Their current sessions end.', ['name' => $user->name]) }}">{{ __('Reset password') }}</button></form>
          <a class="btn small" href="{{ route('users.edit', $user) }}">{{ __('Edit') }}</a>
        </td>
      </tr>
    @empty
      <tr><td colspan="6" class="empty">{{ __('No users found.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $users->links() }}
</div>
@endsection
