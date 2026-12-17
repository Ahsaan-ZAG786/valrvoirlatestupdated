<!doctype html>
<html lang="en-GB">
<head>
<meta name="robots" content="noindex,nofollow,noarchive,nosnippet">
  <meta charset="utf-8">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in | VALEVOIR Admin</title>
  <link rel="stylesheet" href="/css/admin.css">
</head>
<body>
  <main class="login">
    <div class="card login-card">
      <div class="wordmark">VALEVOIR</div>
      <h1>Admin sign in</h1>
      <form method="POST" action="{{ route('login.post') }}" class="stack">
        @csrf
        <input type="hidden" name="_token" value="{{ csrf_token() }}">
        <input type="hidden" name="next" value="{{ old('next', $next) }}">
        <label>
          Email
          <input name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
        </label>
        <label>
          Password
          <input name="password" type="password" autocomplete="current-password" required>
        </label>
        @if($errors->any())
          <p class="alert" role="alert" style="padding:10px 12px;border-radius:6px">{{ $errors->first() }}</p>
        @endif
        <button class="btn primary block" type="submit">Sign in</button>
      </form>
      <p class="mu" style="margin:16px 0 0;font-size:12px">
        <a href="/">← Back to storefront</a>
      </p>
    </div>
  </main>
</body>
</html>
