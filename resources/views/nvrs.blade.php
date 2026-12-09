@extends('nvr-shell')
@section('title', 'Live view')
@section('station-class', 'live-station')
@section('content')
<section class="monitor" aria-label="Pantauan NVR">
<header class="toolbar">
    <div class="monitor-heading">
        <h1>Pantauan langsung</h1>
        <p id="live-camera-count"></p>
    </div>
    <div class="pager">
        <span id="page-status" aria-live="polite"></span>
        <button id="previous" type="button" aria-label="Halaman kamera sebelumnya">←</button>
        <button id="next" type="button" aria-label="Halaman kamera berikutnya">→</button>
    </div>
</header>
<div id="nvr-filter" class="camera-groups" role="group" aria-label="Filter perangkat NVR">
    <button type="button" value="all" aria-pressed="true">Semua NVR</button>
    @foreach(collect($channels)->unique('nvr') as $channel)
        <button type="button" value="{{ $channel['nvr'] }}" aria-pressed="false">{{ $channel['nvrName'] }}</button>
    @endforeach
    <button type="button" value="custom" aria-pressed="false" disabled>Tampilan saya</button>
    <button id="edit-live-view" class="edit-live-view" type="button" @disabled(!$channels)>Atur tampilan</button>
</div>
<dialog id="live-view-editor" class="live-view-editor" aria-labelledby="live-view-title" data-user="{{ auth()->id() }}">
    <form id="live-view-form">
        <header class="view-editor-header">
            <h2 id="live-view-title">Atur tampilan saya</h2>
            <button id="close-live-view" type="button">Batal</button>
        </header>
        <div class="view-editor-fields">
            <label>Susunan
                <select id="live-view-layout">
                    <option value="grid">Grid 3×3</option>
                    <option value="focus">1 besar + 5 kecil</option>
                </select>
            </label>
            <label id="live-view-main-field" hidden>Kamera utama
                <select id="live-view-main">
                    <option value="">Pilih kamera utama</option>
                    @foreach($channels as $channel)
                        <option value="{{ $channel['id'] }}">{{ $channel['name'] }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <p id="live-view-selection" aria-live="polite"></p>
        <div class="view-editor-cameras">
            @foreach(collect($channels)->groupBy('nvr') as $group)
                <fieldset>
                    <legend>{{ $group->first()['nvrName'] }}</legend>
                    @foreach($group as $channel)
                        <label><input type="checkbox" name="view-camera" value="{{ $channel['id'] }}"> D{{ $channel['channel'] }}</label>
                    @endforeach
                </fieldset>
            @endforeach
        </div>
        <p id="live-view-error" role="alert" hidden></p>
        <footer class="view-editor-footer">
            <button type="submit" class="primary">Simpan tampilan</button>
        </footer>
    </form>
</dialog>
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
<script type="module" src="{{ asset('assets/nvrs.js') }}?v=20261202-restore-view"></script>
@endsection
