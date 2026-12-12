@extends('nvr-shell')
@section('title', 'Live view')
@section('station-class', 'live-station')
@section('content')
<section class="monitor" aria-label="Pantauan NVR">
<header class="toolbar">
    <div class="monitor-heading">
        <h1>Pantauan langsung</h1>
        <p id="live-camera-count" aria-live="polite"></p>
    </div>
    <div class="camera-search">
        <input id="camera-query" type="search" autocomplete="off" aria-label="Cari area atau kamera di semua NVR" placeholder="Cari area atau kamera di semua NVR">
        <button id="clear-query" type="button" hidden>Reset</button>
    </div>
    <div class="pager">
        <button id="focus-layout" type="button" aria-pressed="false" title="Perbesar kamera pertama di halaman ini">5+1</button>
        <span id="page-status" aria-live="polite"></span>
        <button id="previous" type="button" aria-label="Halaman kamera sebelumnya">←</button>
        <button id="next" type="button" aria-label="Halaman kamera berikutnya">→</button>
    </div>
</header>
<div id="nvr-filter" class="camera-groups" role="group" aria-label="Filter perangkat NVR">
    <button type="button" value="all" aria-pressed="true">Semua NVR</button>
    @if(auth()->user()->isAdministrator())
        <a class="edit-labels" href="{{ route('settings.cameras') }}">Edit label</a>
    @endif
    @foreach(collect($channels)->pluck('area')->filter(fn ($area) => $area !== '' && !in_array(mb_strtolower($area), $hiddenAreas, true))->unique(fn ($area) => mb_strtolower($area))->sort() as $area)
        <button type="button" class="area-chip" value="area:{{ $area }}" aria-pressed="false">{{ $area }}</button>
    @endforeach
    @foreach(collect($channels)->unique('nvr') as $channel)
        <button type="button" value="{{ $channel['nvr'] }}" aria-pressed="false">{{ $channel['nvrName'] }}</button>
    @endforeach
</div>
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
<script type="module" src="{{ asset('assets/nvrs.js') }}?v=20261209-areas"></script>
@endsection
