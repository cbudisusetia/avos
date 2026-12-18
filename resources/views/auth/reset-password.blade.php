@extends('layouts.guest')
@section('title', __('Set password'))
@section('content')
<form method="POST" action="{{ route('password.update') }}">
  @csrf
  <input type="hidden" name="token" value="{{ $token }}">
  <x-field name="email" type="email" :label="__('Email')" :value="$email" required readonly/>
  <x-field name="password" type="password" :label="__('New password')" required autocomplete="new-password" :hint="__('At least :n characters.', ['n' => \App\Models\Setting::get('password_min_length', 6)])"/>
  <x-field name="password_confirmation" type="password" :label="__('Repeat new password')" required autocomplete="new-password"/>
  <button class="btn primary" type="submit">{{ __('Set password') }}</button>
</form>
@endsection
