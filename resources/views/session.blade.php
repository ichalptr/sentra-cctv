<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#fbf9f8">
    <title>{{ $setup ? 'Setup awal' : 'Masuk' }} — Sentra</title>
    <link rel="stylesheet" href="{{ asset('assets/security.css') }}?v=technolife-20261031">
    <link rel="stylesheet" href="{{ asset('assets/technolife.css') }}?v=20261101-2">
</head>
<body class="auth-page">
<main class="login-card">
    <div class="brand"><span class="brand-symbol"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 8 3v6c0 5-5 8-8 10-3-2-8-5-8-10V6Z"/><path d="m8 12 3 3 5-6"/></svg></span><span><span class="brand-name">sentra<span>.</span></span><span class="brand-by">BY TECHNOLIFE</span></span></div>
    <h1>{{ $setup ? 'Buat akun administrator' : 'Masuk ke workspace' }}</h1>
    <p class="login-intro">{{ $setup ? 'Siapkan akses pertama ke Sentra. Gunakan password minimal 12 karakter.' : 'Pantau kamera dan tinjau kejadian kantor melalui satu workspace.' }}</p>
    @if(session('status'))<div class="status" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="errors" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <form method="post" action="{{ $setup ? route('setup') : route('login') }}">@csrf
        @if($setup)<label>Nama<input name="name" value="{{ old('name') }}" maxlength="80" required autocomplete="name"></label>@endif
        <label>Email<input type="email" name="email" value="{{ old('email') }}" required autocomplete="username" maxlength="190"></label>
        <label>Password<input type="password" name="password" required {{ $setup ? 'minlength=12' : '' }} maxlength="128" autocomplete="{{ $setup ? 'new-password' : 'current-password' }}"></label>
        @if($setup)<label>Konfirmasi password<input type="password" name="password_confirmation" minlength="12" maxlength="128" required autocomplete="new-password"></label>@endif
        <button class="primary" type="submit">{{ $setup ? 'Buat akun administrator' : 'Masuk' }}</button>
    </form>
    <p class="login-foot">{{ $setup ? 'Pembuatan akun pertama hanya tersedia dari komputer server.' : 'Gunakan akun yang diberikan Administrator IT. Akses kamera mengikuti izin akun Anda.' }}</p>
</main>
</body>
</html>
