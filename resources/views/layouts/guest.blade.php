<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>@yield('title', 'AVOS') · Avitek Operations Suite</title>
  <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
  <link rel="icon" type="image/png" href="{{ asset('favicon-32.png') }}" sizes="32x32">
  <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap">
  <link rel="stylesheet" href="{{ asset('css/avos.css') }}?v={{ filemtime(public_path('css/avos.css')) }}">
</head>
<body>
<main class="guest">
  <div class="guest-card">
    <div class="brand brand-logo">
      <div class="brand-link">
        <img src="{{ asset('img/avion-logo.png') }}" alt="Avion Visi Teknologi" width="200" height="58">
        <span class="brand-app"><strong>AVOS</strong> · Avitek Operations Suite</span>
      </div>
    </div>
    @include('partials.alerts')
    @yield('content')
    <div class="guest-foot lang-switch">
      <span class="muted">PT Avion Visi Teknologi</span>
      <span><a href="{{ route('locale', 'id') }}" class="{{ app()->getLocale() === 'id' ? 'on' : '' }}">ID</a><a href="{{ route('locale', 'en') }}" class="{{ app()->getLocale() === 'en' ? 'on' : '' }}">EN</a></span>
    </div>
  </div>
</main>
</body>
</html>
