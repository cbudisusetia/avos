@extends('layouts.guest')
@section('title', __('Sign in'))
@section('content')
<form method="POST" action="{{ url('login') }}">
  @csrf
  <x-field name="username" :label="__('Username or email')" required autofocus autocomplete="username"/>
  <x-field name="password" type="password" :label="__('Password')" required autocomplete="current-password"/>
  <button class="btn primary" type="submit">{{ __('Sign in') }}</button>
</form>
<p class="small" style="margin:14px 0 0"><a href="{{ route('password.request') }}">{{ __('Forgot password?') }}</a></p>
@endsection
