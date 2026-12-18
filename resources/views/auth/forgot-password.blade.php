@extends('layouts.guest')
@section('title', __('Forgot password'))
@section('content')
<p class="muted" style="margin-top:0">{{ __('Enter your username or email. We will email you a link to set a new password.') }}</p>
<form method="POST" action="{{ route('password.email') }}">
  @csrf
  <x-field name="username" :label="__('Username or email')" required autofocus/>
  <button class="btn primary" type="submit">{{ __('Send reset link') }}</button>
</form>
<p class="small" style="margin:14px 0 0"><a href="{{ route('login') }}">{{ __('Back to sign in') }}</a></p>
@endsection
