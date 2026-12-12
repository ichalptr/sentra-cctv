<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#171c21">
    <title>@yield('title') · Sentra</title>
    <link rel="stylesheet" href="{{ asset('assets/nvrs.css') }}?v=20261212-console">
    <link rel="stylesheet" href="{{ asset('assets/sentra-brand.css') }}?v=20261212-console">
</head>
<body class="station @yield('station-class')">
<a class="skip" href="#content">Langsung ke konten</a>
<header class="station-bar">
    <a class="station-brand" href="{{ route('nvr.index') }}" aria-label="Sentra Technolife, Live view">@include('sentra-brand')</a>
    <nav class="station-nav" aria-label="Navigasi utama">
        <a href="{{ route('nvr.index') }}" @if(request()->is('/') || request()->routeIs('nvr.index')) aria-current="page" @endif>Live View</a>
        @if(auth()->user()->canViewRecordings())<a href="{{ route('nvr.playback') }}" @if(request()->routeIs('nvr.playback')) aria-current="page" @endif>Playback</a>@endif
        @if(auth()->user()->isAdministrator())<a href="{{ route('settings.nvr') }}" @if(request()->routeIs('settings.*')) aria-current="page" @endif>Pengaturan</a>@endif
    </nav>
    <div class="identity">
        <p class="clock" id="station-clock"><span id="station-date"></span><b id="station-time"></b></p>
        <span class="identity-name">{{ auth()->user()->name }}</span>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="exit">Keluar</button></form>
    </div>
</header>
<main id="content">
@if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@yield('content')
</main>
<script src="{{ asset('assets/nvr-shell.js') }}?v=20261212-console" defer></script>
@yield('scripts')
</body></html>
