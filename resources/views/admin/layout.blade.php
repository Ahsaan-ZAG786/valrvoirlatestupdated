<!doctype html>
<html lang="en-GB">
<head>
<meta name="robots" content="noindex,nofollow,noarchive,nosnippet">
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Admin | VALEVOIR')</title>
  <link rel="stylesheet" href="/css/admin.css">
</head>
<body>
@php
  $user = Auth::guard('admin')->user();
  $path = '/' . ltrim(request()->path(), '/');
  $nav = [
    ['Overview', '/admin'],
    ['Orders', '/admin/orders'],
    ['Products', '/admin/products'],
    ['Collections', '/admin/collections'],
    ['Inventory', '/admin/inventory'],
    ['Customers', '/admin/customers'],
    ['Discounts', '/admin/discounts'],
    ['Content & Pages', '/admin/pages'],
    ['Blog', '/admin/blog'],
    ['Theme Editor', '/admin/theme'],
    ['Media Library', '/admin/media'],
    ['Analytics', '/admin/analytics'],
    ['Settings', '/admin/settings'],
  ];
@endphp
<div class="shell">
  <aside class="side" id="admin-side" aria-label="Admin navigation">
    <div class="wordmark light">VALEVOIR</div>
    <nav>
      @foreach($nav as [$label, $href])
        @php
          $isActive = $href === '/admin' ? $path === '/admin' : str_starts_with($path, $href);
          $isProductsRoot = $href === '/admin/products' && $path !== '/admin/products';
        @endphp
        <div class="navgrp">
          <a href="{{ $href }}" class="{{ ($isActive && !$isProductsRoot) ? 'on' : '' }}">{{ $label }}</a>
          @if($href === '/admin/products' && str_starts_with($path, '/admin/products'))
            <div class="sub">
              <a href="/admin/products" class="{{ $path === '/admin/products' ? 'on' : '' }}">All products</a>
              <a href="/admin/products/new" class="{{ $path === '/admin/products/new' ? 'on' : '' }}">Add product</a>
            </div>
          @endif
        </div>
      @endforeach
    </nav>
    <a href="/" class="side-foot" target="_blank">View storefront</a>
  </aside>

  <div class="scrim" id="admin-scrim" style="display:none" onclick="toggleSide(false)"></div>

  <div class="main">
    <header class="top">
      <button class="btn menu" type="button" onclick="toggleSide()" aria-label="Toggle navigation">☰</button>
      <span class="grow"></span>
      @if($user)
        <span class="who">{{ $user->name }} <small>{{ strtolower($user->role) }}</small></span>
        <form method="POST" action="{{ route('logout') }}" style="margin:0">
          @csrf
          <button class="btn" type="submit">Sign out</button>
        </form>
      @endif
    </header>
    <div class="content">
      @yield('content')
    </div>
  </div>
</div>

<div class="toasts" id="toasts" aria-live="polite"></div>

<script>
  function toggleSide(force) {
    const s = document.getElementById('admin-side');
    const sc = document.getElementById('admin-scrim');
    const open = typeof force === 'boolean' ? force : !s.classList.contains('open');
    s.classList.toggle('open', open);
    sc.style.display = open ? 'block' : 'none';
  }

  function showToast(msg, kind = 'ok') {
    const wrap = document.getElementById('toasts');
    const el = document.createElement('div');
    el.className = 'toast' + (kind === 'err' ? ' err' : '');
    el.textContent = msg;
    wrap.appendChild(el);
    setTimeout(() => el.remove(), 3800);
  }

  async function api(url, method = 'GET', body = null) {
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const opts = {
      method,
      headers: {
        'Accept': 'application/json',
        'X-CSRF-TOKEN': token,
      },
    };
    if (body !== null && !(body instanceof FormData)) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    } else if (body instanceof FormData) {
      opts.body = body;
    }
    const r = await fetch(url, opts);
    const j = await r.json().catch(() => ({}));
    if (!r.ok) {
      const err = new Error(j.error || j.message || 'Request failed.');
      err.fields = j.fields;
      throw err;
    }
    return j;
  }

  @if(session('toast'))
    showToast(@json(session('toast')));
  @endif
  @if(session('toast_err'))
    showToast(@json(session('toast_err')), 'err');
  @endif
</script>
@stack('scripts')
</body>
</html>
