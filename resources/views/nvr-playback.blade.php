@extends('nvr-shell')
@section('title', 'Playback')
@section('content')
<div class="page-head"><h1>Playback</h1></div>
<div class="rec-devices" aria-label="Pilih channel NVR">
    @foreach($groups as $group)
    <section class="rec-device"><h2>{{ $group['name'] }}</h2><div class="rec-channels">
        @foreach($group['items'] as $number => $item)
            @if($item)
            <a href="{{ route('nvr.playback', ['camera' => $item['id']]) }}" aria-label="{{ $item['name'] }}" @if($camera['id'] === $item['id']) aria-current="true" @endif>D{{ $number }}</a>
            @else
            <span title="Channel belum diaktifkan">D{{ $number }}</span>
            @endif
        @endforeach
    </div></section>
    @endforeach
</div>
@if($camera)
<section class="rec-period">
    <h2>{{ $camera['name'] }}</h2>
    @if($oldest)
        <p>Rekaman tertua di NVR <strong>{{ $oldest->format('d/m/Y H:i:s') }} WIB</strong></p>
        @if($warning)<p class="notice error" role="alert">{{ $warning }}</p>@endif
        <form action="{{ route('nvr.playback') }}" method="get" class="playback-search">
            <input type="hidden" name="camera" value="{{ $camera['id'] }}">
            <label>Mulai (WIB)<input type="datetime-local" name="start" step="1" required min="{{ $oldest->format('Y-m-d\TH:i:s') }}" max="{{ $now->format('Y-m-d\TH:i:s') }}" value="{{ $start->format('Y-m-d\TH:i:s') }}"></label>
            <button class="primary">Putar rekaman</button>
        </form>
    @else
        <p role="status">{{ $period['error'] ?? 'Tidak ada rekaman yang ditemukan untuk channel ini.' }}</p>
        <a href="{{ route('nvr.playback', ['camera' => $camera['id']]) }}">Periksa kembali</a>
    @endif
</section>
@if($url)
<section class="screen"><div class="caption"><h2>{{ $camera['name'] }}</h2><p>{{ $start->format('d/m/Y H:i:s') }} WIB · hingga 5 menit</p></div>
<video id="recording-player" controls playsinline preload="none" data-src="{{ $url }}" data-duration="{{ $duration }}" aria-label="Rekaman {{ $camera['name'] }}"></video>
<p class="caption" id="recording-status" role="status">Menghubungkan ke rekaman NVR…</p></section>
@endif
@else<div class="blank"><h2>Belum ada kamera untuk playback</h2><p>Administrator dapat mengaktifkan channel NVR dan memberikan akses kamera pada akun Anda.</p></div>@endif
@endsection
@section('scripts')
@if($url)<script src="{{ asset('assets/hls.min.js') }}"></script>
<script src="{{ asset('assets/nvr-playback.js') }}" defer></script>@endif
@endsection
