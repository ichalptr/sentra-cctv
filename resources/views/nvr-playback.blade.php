@extends('nvr-shell')
@section('title', 'Playback')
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
                    </form>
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
                        <div id="recording-coverage" class="recording-coverage" aria-hidden="true"></div>
                        <input id="recording-position" type="range" min="{{ $dayMin }}" max="{{ $dayEnd - 1 }}" value="{{ $start->timestamp }}" step="1">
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
                        <h3>{{ $group['name'] }}</h3>
                        <div class="rec-channels">
                            @foreach($group['items'] as $number => $item)
                                @if($item)
                                    <a href="{{ route('nvr.playback', ['camera' => $item['id']]) }}" aria-label="{{ $item['name'] }}" @if(($camera['id'] ?? null) === $item['id']) aria-current="true" @endif>D{{ $number }}</a>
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
<script src="{{ asset('assets/nvr-playback.js') }}?v=20261201-index" defer></script>@endif
@endsection
