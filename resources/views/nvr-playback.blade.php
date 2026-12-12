@extends('nvr-shell')
@section('title', 'Playback')
@section('station-class', 'playback-station')
@section('content')
<div class="page-head"><h1>Playback</h1></div>
<div class="playback-desk">
    <div class="playback-stage">
        @if($camera)
            <section class="rec-period">
                <h2>{{ $camera['name'] }}</h2>
                @if($oldest)
                    <p>Rekaman tertua di NVR <strong>{{ $oldest->format('d/m/Y H:i:s') }} WIB</strong></p>
                    @if($warning)<p class="notice error" role="alert">{{ $warning }}</p>@endif
                    <form action="{{ route('nvr.playback') }}" method="get" class="playback-search">
                        <input type="hidden" name="camera" value="{{ $camera['id'] }}">
                        <label>Tanggal rekaman (WIB)
                            <input type="date" name="date" required min="{{ $oldest->toDateString() }}" max="{{ $now->toDateString() }}" value="{{ $day->toDateString() }}">
                        </label>
                        <button class="primary">Buka tanggal</button>
                        @if($dayMin < $dayEnd)
                            <button type="button" id="open-download" aria-controls="download-panel" aria-expanded="false">Unduh rekaman</button>
                        @endif
                    </form>
                    @if($dayMin < $dayEnd)
                        <section id="download-panel" hidden aria-label="Unduh rekaman">
                            <h3>Unduh {{ $camera['name'] }} · {{ $day->format('d/m/Y') }} WIB</h3>
                            <form id="download-form" method="post" action="{{ route('nvr.downloads') }}">
                                @csrf
                                <input type="hidden" name="camera" value="{{ $camera['id'] }}">
                                <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                                <div class="download-row">
                                    <label><input type="radio" name="mode" value="clip" checked> Durasi tertentu</label>
                                    <label><input type="radio" name="mode" value="day"> Semua rekaman tanggal ini</label>
                                </div>
                                <div class="download-row" id="download-clip">
                                    <label>Mulai (WIB) <input type="time" name="time" step="1" required value="{{ $start->format('H:i:s') }}"></label>
                                    <button type="button" id="download-current">Gunakan posisi video</button>
                                    <label>Durasi (menit) <input type="number" name="minutes" min="1" max="1440" value="5" required></label>
                                </div>
                                <p>Setiap file maksimal 15 menit. Waktu tanpa rekaman dilewati. Unduhan sehari bisa mencapai puluhan GB.</p>
                                <button class="primary" type="submit">Siapkan unduhan</button>
                            </form>
                            <p role="status" id="download-status"></p>
                            <button type="button" id="download-all" hidden>Simpan semua ke folder</button>
                            <button type="button" id="download-stop" hidden>Hentikan</button>
                            <div id="download-parts"></div>
                        </section>
                    @endif
                @else
                    <p role="status">{{ $period['error'] ?? 'Tidak ada rekaman yang ditemukan untuk channel ini.' }}</p>
                    <a href="{{ route('nvr.playback', ['camera' => $camera['id']]) }}">Periksa kembali</a>
                @endif
            </section>
            @if($oldest && $dayMin < $dayEnd)
                <section class="screen">
                    <video id="recording-player" controls playsinline preload="none" aria-label="Rekaman {{ $camera['name'] }}"></video>
                    <section id="recording-timeline" class="recording-timeline"
                        data-endpoint="{{ route('nvr.playback') }}"
                        data-camera="{{ $camera['id'] }}"
                        data-date="{{ $day->toDateString() }}"
                        data-midnight="{{ $day->timestamp }}"
                        data-clip="{{ json_encode($clip, JSON_THROW_ON_ERROR) }}">
                        <div class="timeline-head">
                            <label for="recording-position">Timeline rekaman</label>
                            <output for="recording-position" id="recording-clock">{{ $start->format('H:i:s') }} WIB</output>
                        </div>
                        <div class="timeline-track">
                            <div id="recording-coverage" class="recording-coverage" aria-hidden="true"></div>
                            <input id="recording-position" type="range" min="{{ $dayMin }}" max="{{ $dayEnd - 1 }}" value="{{ $start->timestamp }}" step="1">
                        </div>
                        <div id="recording-ticks" class="timeline-ticks" aria-hidden="true"></div>
                        <div class="timeline-bounds">
                            <span>{{ \Carbon\CarbonImmutable::createFromTimestamp($dayMin, 'Asia/Jakarta')->format('H:i:s') }}</span>
                            <span id="recording-day-end">{{ \Carbon\CarbonImmutable::createFromTimestamp($dayEnd - 1, 'Asia/Jakarta')->format('H:i:s') }}</span>
                        </div>
                        <div class="timeline-actions">
                            <button type="button" id="recording-back" aria-label="Mundur lima menit">−5 menit</button>
                            <button type="button" id="recording-start" class="primary">Putar dari posisi ini</button>
                            <button type="button" id="recording-forward" aria-label="Maju lima menit">+5 menit</button>
                        </div>
                        <div class="timeline-availability">
                            <p id="recording-availability" role="status">Membaca ketersediaan rekaman dari NVR…</p>
                            <button type="button" id="recording-refresh">Perbarui ketersediaan</button>
                        </div>
                        <details id="recording-ranges" hidden>
                            <summary>Daftar rentang rekaman</summary>
                            <ul id="recording-range-list"></ul>
                        </details>
                        <p id="recording-status" role="status">Pilih posisi pada timeline atau mulai dari awal.</p>
                    </section>
                </section>
            @endif
        @else
            <div class="blank"><h2>Belum ada kamera untuk playback</h2><p>Administrator dapat mengaktifkan channel NVR dan memberikan akses kamera pada akun Anda.</p></div>
        @endif
    </div>
    @if($groups)
        <aside class="playback-cameras" aria-label="Pemilih kamera">
            <h2>Kamera</h2>
            <div class="rec-devices">
                @foreach($groups as $group)
                    <section class="rec-device">
                        <h3>{{ $group['name'] }}
                            @if(auth()->user()->isAdministrator())
                                <a class="edit-labels" href="{{ route('settings.cameras', ['nvr' => $group['id']]) }}">Edit label</a>
                            @endif
                        </h3>
                        <div class="rec-channels">
                            @foreach($group['items'] as $number => $item)
                                @if($item)
                                    <a href="{{ route('nvr.playback', ['camera' => $item['id']]) }}" title="{{ $item['name'] }}" aria-label="{{ $item['name'] }}" @if(($camera['id'] ?? null) === $item['id']) aria-current="true" @endif>D{{ $number }}@if($item['alias'] !== '' || $item['area'] !== '')<small>{{ $item['alias'] ?: $item['area'] }}</small>@endif</a>
                                @else
                                    <span title="Channel belum diaktifkan">D{{ $number }}</span>
                                @endif
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        </aside>
    @endif
</div>
@endsection
@section('scripts')
@if($oldest && $dayMin < $dayEnd)<script src="{{ asset('assets/hls.min.js') }}"></script>
<script src="{{ asset('assets/nvr-playback.js') }}?v=20261212-console" defer></script>@endif
@endsection
