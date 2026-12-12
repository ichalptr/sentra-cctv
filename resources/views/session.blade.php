<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#0f1317">
    <title>{{ $setup ? 'Setup awal' : 'Masuk' }} — Sentra</title>
    <link rel="stylesheet" href="{{ asset('assets/nvrs.css') }}?v=20261212-console">
    <link rel="stylesheet" href="{{ asset('assets/sentra-brand.css') }}?v=20261212-console">
    <link rel="stylesheet" href="{{ asset('assets/sentra-auth.css') }}?v=20261212-console">
</head>
<body class="auth-page">
<main class="login-card">
    @include('sentra-brand')
    <h1>{{ $setup ? 'Buat akun administrator' : 'Masuk ke Sentra' }}</h1>
    <p class="login-intro">{{ $setup ? 'Siapkan akses pertama ke Sentra. Gunakan password minimal 12 karakter.' : 'Masuk untuk membuka pantauan kamera ruang security.' }}</p>
    @if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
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
