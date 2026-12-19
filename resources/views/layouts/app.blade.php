@php
  $u = auth()->user();
  $pendingApprovals = $u->canDo('approvals.decide') ? \App\Models\ApprovalRequest::where('status', 'pending')->count() : 0;
  $nav = [
    __('Overview') => [
      ['dashboard', __('Dashboard'), 'home', true, 'dashboard'],
    ],
    __('Sales') => [
      ['quotations.index', __('Quotations'), 'file', $u->canDo('quotations.manage'), 'quotations.*'],
      ['orders.index', __('Customer orders'), 'cart', $u->canDo('orders.manage'), 'orders.*'],
      ['projects.index', __('Projects'), 'folder', $u->canDo('projects.manage') || $u->canDo('orders.manage') || $u->hasRole('project_manager'), 'projects.*'],
      ['demo.index', __('Demo units'), 'presentation', $u->canDo('demo.manage'), 'demo.*'],
    ],
    __('Operations') => [
      ['approvals.index', __('Approvals'), 'shield', $u->canDo('approvals.decide'), 'approvals.*', $pendingApprovals],
      ['purchase-orders.index', __('Supplier POs'), 'receipt', $u->canDo('purchasing.manage'), 'purchase-orders.*'],
      ['supplier-invoices.index', __('Supplier invoices'), 'file', $u->canDo('purchasing.manage'), 'supplier-invoices.*'],
      ['receiving.index', __('Receive goods'), 'truck', $u->canDo('stock.receive'), 'receiving.*'],
      ['stock.index', __('Stock'), 'box', $u->canDo('stock.browse'), 'stock.*'],
      ['delivery.index', __('Delivery orders'), 'truck', $u->canDo('delivery.manage'), 'delivery.*'],
      ['returns.index', __('Returns / RMA'), 'list', $u->canDo('delivery.manage'), 'returns.*'],
      ['invoices.index', __('Invoices'), 'receipt', $u->canDo('invoices.manage'), 'invoices.*'],
      ['payments.index', __('Customer payments'), 'list', $u->canDo('payments.manage'), 'payments.*'],
      ['coretax.index', __('Coretax export'), 'file', $u->canDo('faktur.export'), 'coretax.*'],
      ['warranty.index', __('Warranty & service'), 'wrench', $u->canDo('customers.view'), 'warranty.*|service.*'],
    ],
    __('Master data') => [
      ['customers.index', __('Customers'), 'building', $u->canDo('customers.view'), 'customers.*'],
      ['suppliers.index', __('Suppliers'), 'warehouse', $u->canDo('suppliers.view'), 'suppliers.*'],
      ['products.index', __('Products'), 'chip', $u->canDo('products.view'), 'products.*'],
      ['brands.index', __('Brands'), 'tag', $u->canDo('brands.manage'), 'brands.*'],
    ],
    __('Administration') => [
      ['users.index', __('Users & roles'), 'users', $u->canDo('users.manage'), 'users.*'],
      ['warehouses.index', __('Warehouses'), 'warehouse', $u->canDo('warehouses.manage'), 'warehouses.*'],
      ['imports.index', __('Data import'), 'list', $u->canDo('imports.manage'), 'imports.*'],
      ['settings.edit', __('Settings'), 'cog', $u->canDo('settings.manage'), 'settings.*'],
      ['audit.index', __('Audit log'), 'list', $u->canDo('audit.view'), 'audit.*'],
    ],
  ];
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>@yield('title', 'AVOS') · AVOS</title>
  <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
  <link rel="icon" type="image/png" href="{{ asset('favicon-32.png') }}" sizes="32x32">
  <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap">
  <link rel="stylesheet" href="{{ asset('css/avos.css') }}?v={{ filemtime(public_path('css/avos.css')) }}">
  <script src="{{ asset('js/avos.js') }}?v={{ filemtime(public_path('js/avos.js')) }}" defer></script>
</head>
<body>
<div class="shell">
  <aside class="sidebar" aria-label="{{ __('Main menu') }}">
    <div class="brand brand-logo">
      <a href="{{ route('dashboard') }}" class="brand-link">
        <img src="{{ asset('img/avion-logo-white.png') }}" alt="Avion Visi Teknologi" width="170" height="51">
        <span class="brand-app"><strong>AVOS</strong> · Avitek Operations Suite</span>
      </a>
      <button type="button" class="nav-close" data-nav-toggle aria-label="{{ __('Close menu') }}">&times;</button>
    </div>
    <nav class="nav">
      @foreach ($nav as $group => $items)
        @php $visible = array_filter($items, fn ($i) => $i[3]); @endphp
        @if ($visible)
          <div class="nav-group">
            <div class="nav-group-title">{{ $group }}</div>
            @foreach ($visible as $item)
              @php [$route, $label, $icon, $allowed, $pattern] = $item; $count = $item[5] ?? 0; @endphp
              @if ($route)
                <a href="{{ route($route) }}" class="{{ request()->routeIs(...explode('|', $pattern)) ? 'active' : '' }}" @if(request()->routeIs(...explode('|', $pattern))) aria-current="page" @endif><x-icon :name="$icon"/>{{ $label }}@if($count)<span class="badge orange">{{ $count }}</span>@endif</a>
              @else
                <a class="disabled" aria-disabled="true"><x-icon :name="$icon"/>{{ $label }}<span class="badge">{{ __('soon') }}</span></a>
              @endif
            @endforeach
          </div>
        @endif
      @endforeach
    </nav>
    <div class="sidebar-user">
      <div class="name">{{ $u->name }}</div>
      <div class="roles">{{ $u->roles->map(fn ($r) => $r->name)->join(', ') }}</div>
    </div>
  </aside>
  <div class="nav-backdrop" data-nav-toggle aria-hidden="true"></div>
  <div class="main">
    <header class="topbar">
      <button type="button" class="btn small menu-toggle" data-nav-toggle aria-label="{{ __('Menu') }}"><x-icon name="menu" width="18" height="18"/></button>
      <div class="spacer"></div>
      <div class="lang-switch" aria-label="{{ __('Language') }}">
        <a href="{{ route('locale', 'id') }}" class="{{ app()->getLocale() === 'id' ? 'on' : '' }}">ID</a>
        <a href="{{ route('locale', 'en') }}" class="{{ app()->getLocale() === 'en' ? 'on' : '' }}">EN</a>
      </div>
      <a class="btn small" href="{{ route('security') }}">{{ __('Security') }}@if(auth()->user()->hasTwoFactor()) <span class="badge green" style="margin-left:4px">2FA</span>@endif</a>
      <a class="btn small" href="{{ route('password.change') }}">{{ __('Change password') }}</a>
      <form method="POST" action="{{ route('logout') }}" class="inline">@csrf<button class="btn small" type="submit">{{ __('Sign out') }}</button></form>
    </header>
    <main class="content">
      @include('partials.alerts')
      @yield('content')
    </main>
  </div>
</div>
</body>
</html>
