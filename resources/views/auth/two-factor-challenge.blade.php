@extends('layouts.guest')
@section('title', __('Two-step sign-in'))
@section('content')
<p class="small" style="margin:0 0 14px">{{ __('Open your authenticator app and enter the 6-digit code for AVOS. Lost your phone? Enter one of your recovery codes.') }}</p>
<form method="POST" action="{{ route('two-factor.verify') }}">
  @csrf
  <x-field name="code" :label="__('Code')" required autofocus autocomplete="one-time-code" inputmode="text" maxlength="20"/>
  <button class="btn primary" type="submit">{{ __('Verify') }}</button>
</form>
<p class="small" style="margin:14px 0 0"><a href="{{ route('login') }}">{{ __('Back to sign in') }}</a></p>
@endsection
