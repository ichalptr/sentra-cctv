@extends('nvr-shell')
@section('title', 'Live view')
@section('station-class', 'live-station')
@section('content')
<section class="monitor" aria-label="Pantauan NVR">
<header class="wall-bar">
    <h1>Pantauan langsung</h1>
    <button id="open-filter" class="secondary" type="button" aria-haspopup="dialog" aria-controls="nvr-filter">
        <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7h6m4 0h8M3 17h10m4 0h4"/><circle cx="11" cy="7" r="2"/><circle cx="15" cy="17" r="2"/></svg>
        <span id="filter-title">Area &amp; NVR</span>
    </button>
    <div class="camera-search" role="search">
        <input id="camera-query" type="search" autocomplete="off" aria-label="Cari area atau kamera di semua NVR" placeholder="Cari area atau kamera">
        <button id="clear-query" type="button" hidden>Reset</button>
    </div>
    <div class="wall-tools">
        <span class="wall-count" id="live-camera-count" aria-live="polite"></span>
        <div class="pager">
            <span id="page-status" aria-live="polite"></span>
            <button id="previous" type="button" aria-label="Halaman kamera sebelumnya">←</button>
            <button id="next" type="button" aria-label="Halaman kamera berikutnya">→</button>
        </div>
        <button id="wall-mode" type="button" class="secondary" aria-pressed="false">Layar penuh</button>
    </div>
    <dialog id="nvr-filter" aria-labelledby="filter-heading">
        <div class="filter-head">
            <h2 id="filter-heading">Pilih area atau NVR</h2>
            <button type="button" id="close-filter" aria-label="Tutup filter">✕</button>
        </div>
        <input id="filter-query" type="search" placeholder="Cari nama area atau NVR" aria-label="Cari nama area atau NVR" autocomplete="off" autofocus>
        <div class="filter-list">
            <section id="recorder-group">
                <h3>Perangkat NVR</h3>
                <div class="camera-groups">
                    @foreach(collect($channels)->unique('nvr') as $channel)
                        <button type="button" value="{{ $channel['nvr'] }}" aria-pressed="false">{{ $channel['nvrName'] }}</button>
                    @endforeach
                </div>
            </section>
            <section id="area-group">
                <h3>Area</h3>
                <div class="camera-groups">
                    @foreach(collect($channels)->pluck('area')->filter(fn ($area) => $area !== '' && !in_array(mb_strtolower($area), $hiddenAreas, true))->unique(fn ($area) => mb_strtolower($area))->sort(SORT_NATURAL | SORT_FLAG_CASE) as $area)
                        <button type="button" class="area-chip" value="area:{{ $area }}" aria-pressed="false">{{ $area }}</button>
                    @endforeach
                </div>
            </section>
            <p id="filter-empty" hidden>Area atau NVR tidak ditemukan.</p>
        </div>
        <div class="filter-head">
            <button type="button" value="all" aria-pressed="true">Semua NVR</button>
            @if(auth()->user()->isAdministrator())
                <a class="edit-labels" href="{{ route('settings.cameras') }}">Edit label</a>
            @endif
        </div>
    </dialog>
</header>
<div id="no-matches" class="blank" hidden><h2>Tidak ada kamera yang cocok</h2><p>Coba nama lain atau reset pencarian untuk melihat semua kamera.</p></div>
<div id="nvr-grid" class="grid"></div>
<div id="empty" class="blank" hidden><h2>Belum ada kamera untuk ditampilkan</h2>@if(auth()->user()->isAdministrator())<p>Pilih perangkat dan aktifkan kamera untuk ruang pantau ini.</p><a href="{{ route('settings.nvr') }}">Buka pengaturan NVR →</a>@else<p>Hubungi administrator untuk mendapatkan akses kamera.</p>@endif</div>
</section>
@endsection
@section('scripts')
<script>
window.SENTRA_NVR_CHANNELS = {{ Illuminate\Support\Js::from($channels) }};
window.SENTRA_PLAYBACK_URL = {{ Illuminate\Support\Js::from(auth()->user()->canViewRecordings() ? route('nvr.playback') : null) }};
</script>
<script src="{{ asset('assets/hls.min.js') }}"></script>
<script type="module" src="{{ asset('assets/nvrs.js') }}?v=20261214-live-profile"></script>
@endsection
