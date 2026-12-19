@extends('layouts.app')
@section('title', __('Security'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Security') }}</h1><div class="sub">{{ __('Two-step sign-in with an authenticator app (Google Authenticator, Microsoft Authenticator, Authy).') }}</div></div></div>

@if($codes)
<div class="card" style="margin-bottom:16px;border-color:var(--orange)">
  <div class="card-head"><h2>{{ __('Your recovery codes') }}</h2></div>
  <div class="card-body">
    <p class="small">{{ __('Save these codes somewhere safe (printed, or in a password manager). Each code works once if you lose your phone. They are shown only now.') }}</p>
    <div class="mono" style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;font-size:16px">@foreach($codes as $c)<div>{{ $c }}</div>@endforeach</div>
  </div>
</div>
@endif

@if($user->hasTwoFactor())
<div class="grid grid-2">
  <div class="card"><div class="card-head"><h2>{{ __('Two-step sign-in is on') }}</h2><span class="badge green">{{ __('On since :d', ['d' => $user->two_factor_confirmed_at->format('d M Y')]) }}</span></div>
    <div class="card-body">
      <p class="small">{{ __('Recovery codes left: :n', ['n' => count($user->two_factor_recovery_codes ?? [])]) }}</p>
      <form method="POST" action="{{ route('security.recovery') }}">@csrf
        <x-field name="password" type="password" :label="__('Password')" required autocomplete="current-password"/>
        <button class="btn">{{ __('Make new recovery codes') }}</button>
      </form>
    </div>
  </div>
  @unless($required)
  <div class="card"><div class="card-head"><h2>{{ __('Turn off') }}</h2></div>
    <form method="POST" action="{{ route('security.disable') }}" class="card-body">@csrf
      <x-field name="password" type="password" :label="__('Password')" required autocomplete="current-password"/>
      <x-field name="code" :label="__('Code from the app')" required autocomplete="one-time-code"/>
      <button class="btn">{{ __('Turn off two-step sign-in') }}</button>
    </form>
  </div>
  @endunless
</div>
@else
<div class="card">
  <div class="card-head"><h2>{{ __('Turn on two-step sign-in') }}</h2>@if($required)<span class="badge amber">{{ __('Required for superusers') }}</span>@endif</div>
  <div class="card-body" style="display:grid;grid-template-columns:220px 1fr;gap:24px;align-items:start">
    <div style="background:#fff;padding:10px;border:1px solid var(--border);border-radius:8px">{!! $qr !!}</div>
    <div>
      <ol class="small" style="margin-top:0;padding-left:18px;line-height:1.7">
        <li>{{ __('Install an authenticator app on your phone, e.g. Google Authenticator or Microsoft Authenticator.') }}</li>
        <li>{{ __('In the app, add an account and scan this QR code.') }} <span class="muted">{{ __('Cannot scan? Enter this key:') }}</span> <span class="mono">{{ trim(chunk_split($secret, 4, ' ')) }}</span></li>
        <li>{{ __('Enter the 6-digit code the app shows, plus your password.') }}</li>
      </ol>
      <form method="POST" action="{{ route('security.enable') }}" class="form-grid">@csrf
        <x-field name="code" :label="__('Code from the app')" required autocomplete="one-time-code" maxlength="10"/>
        <x-field name="password" type="password" :label="__('Password')" required autocomplete="current-password"/>
        <div class="full"><button class="btn primary">{{ __('Turn on') }}</button></div>
      </form>
    </div>
  </div>
</div>
@endif
@endsection
