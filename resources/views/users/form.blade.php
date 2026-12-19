@extends('layouts.app')
@section('title', $user->exists ? $user->name : __('New user'))
@section('content')
@php $userRoles = old('roles', $user->exists ? $user->roles->pluck('id')->all() : []); @endphp
<div class="page-head"><div class="grow"><h1>{{ $user->exists ? __('Edit user') : __('New user') }}</h1></div></div>
<form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" class="stack">
  @csrf @if($user->exists) @method('PUT') @endif
  <div class="card"><div class="card-head"><h2>{{ __('Account') }}</h2></div><div class="card-body form-grid">
    <x-field name="name" :label="__('Full name')" :value="$user->name" required/>
    <x-field name="username" :label="__('Username')" :value="$user->username" required :hint="__('Letters, numbers, dash or underscore.')"/>
    <x-field name="email" type="email" :label="__('Work email')" :value="$user->email" :hint="__('Used for password reset, approvals and reminders. Optional for warehouse.')"/>
    <x-field name="whatsapp" :label="__('WhatsApp number')" :value="$user->whatsapp" placeholder="62812..." :hint="__('For WhatsApp reminders. Optional.')"/>
    <x-field name="locale" type="select" :label="__('Language')" :value="$user->locale" required :options="['id' => 'Bahasa Indonesia', 'en' => 'English']"/>
    <x-field name="notes" type="textarea" class="full" :label="__('Notes')" :value="$user->notes"/>
    <x-field name="commission_pct" type="number" step="0.01" min="0" max="100" :label="__('Commission % (account managers)')" :value="$user->commission_pct" :hint="__('Applied to project net margin. Can be overridden per project.')"/>
    @unless($user->exists)
      <x-field name="password" type="text" :label="__('Temporary password')" :hint="__('Leave empty to generate one. The user must change it at first sign-in.')" autocomplete="off"/>
      <div class="field" style="align-self:end"><x-check name="send_link" :label="__('Email a set-password link instead')"/></div>
    @endunless
    <div class="field full"><x-check name="notify_email" :label="__('Send daily reminder email')" :checked="$user->notify_email"/> <x-check name="notify_whatsapp" :label="__('Send daily WhatsApp summary (when WhatsApp is set up)')" :checked="$user->notify_whatsapp"/>
      <div class="muted small">{{ __('Off by default. Reminders always show on the dashboard in AVOS.') }}</div></div>
    <div class="field full"><x-check name="is_active" :label="__('Active (can sign in)')" :checked="$user->is_active"/></div>
  </div></div>
  <div class="card"><div class="card-head"><h2>{{ __('Roles') }}</h2><span class="muted small">{{ __('A user can hold more than one role and gets the rights of each.') }}</span></div><div class="card-body">
    <div class="checks">
      @foreach($roles as $role)
        <label class="check"><input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked(in_array($role->id, $userRoles))> {{ $role->name }}</label>
      @endforeach
    </div>
    @error('roles')<div class="error" style="color:var(--red);margin-top:8px">{{ $message }}</div>@enderror
  </div></div>
  <div class="actions"><button class="btn primary" type="submit">{{ __('Save') }}</button><a class="btn" href="{{ route('users.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
