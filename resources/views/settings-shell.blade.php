@extends('nvr-shell')
@section('title', 'Pengaturan')
@section('content')
<div class="page-head"><h1>Pengaturan</h1></div>
<nav class="settings-nav" aria-label="Bagian pengaturan">
    @foreach(['settings.nvr' => 'Perangkat NVR', 'settings.cameras' => 'Label kamera', 'settings.users' => 'Pengguna & akses'] as $route => $label)
        <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@yield('settings-content')
@endsection
