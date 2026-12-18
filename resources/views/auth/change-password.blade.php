@extends('layouts.app')
@section('title', __('Change password'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Change password') }}</h1>
@if(auth()->user()->must_change_password)<div class="sub">{{ __('You signed in with a temporary password. Please choose your own password to continue.') }}</div>@endif
</div></div>
<div class="card" style="max-width:480px"><div class="card-body">
<form method="POST" action="{{ route('password.change.update') }}" class="stack">
  @csrf @method('PUT')
  <x-field name="current_password" type="password" :label="__('Current password')" required autocomplete="current-password"/>
  <x-field name="password" type="password" :label="__('New password')" required autocomplete="new-password" :hint="__('At least :n characters.', ['n' => \App\Models\Setting::get('password_min_length', 6)])"/>
  <x-field name="password_confirmation" type="password" :label="__('Repeat new password')" required autocomplete="new-password"/>
  <div><button class="btn primary" type="submit">{{ __('Save password') }}</button></div>
</form>
</div></div>
@endsection
