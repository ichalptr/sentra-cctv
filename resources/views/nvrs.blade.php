@extends('nvr-shell')
@section('title', 'Live view')
@section('content')
<div class="page-head"><div><h1>Pantauan langsung</h1><p>{{ count($channels) }} kamera terdaftar dalam akses Anda</p></div></div>
<section class="monitor" aria-label="Pantauan NVR">
<div class="toolbar"><label for="nvr-filter">Perangkat <select id="nvr-filter"><option value="all">Semua NVR</option></select></label><div class="pager"><span id="page-status" aria-live="polite"></span><button id="previous" type="button" aria-label="Halaman kamera sebelumnya">←</button><button id="next" type="button" aria-label="Halaman kamera berikutnya">→</button></div></div>
<div id="nvr-grid" class="grid"></div>
<div id="empty" class="blank" hidden><h2>Belum ada kamera untuk ditampilkan</h2>@if(auth()->user()->isAdministrator())<p>Pilih perangkat dan aktifkan kamera untuk ruang pantau ini.</p><a href="{{ route('settings.nvr') }}">Buka pengaturan NVR →</a>@else<p>Hubungi administrator untuk mendapatkan akses kamera.</p>@endif</div>
</section>
@endsection
@section('scripts')
<script>window.SENTRA_NVR_CHANNELS = {{ Illuminate\Support\Js::from($channels) }};</script>
<script src="{{ asset('assets/hls.min.js') }}"></script>
<script type="module" src="{{ asset('assets/nvrs.js') }}?v=20261126-console"></script>
@endsection
