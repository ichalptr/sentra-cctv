@extends('settings-shell')
@section('settings-content')
@if($selected)
<div class="page-head"><div><h2>Label kamera</h2><p>Nama dan area muncul di Live View, pencarian, dan Playback. Nomor channel tetap sama.</p></div></div>
<nav class="label-devices" aria-label="Pilih NVR untuk mengedit label">
    @foreach($devices as $device)
        <a href="{{ route('settings.cameras', ['nvr' => $device['id']]) }}" @if($device['id'] === $selected['id']) aria-current="page" @endif>{{ $device['name'] }}</a>
    @endforeach
</nav>
<datalist id="known-areas">@foreach($areas as $area)<option value="{{ $area }}"></option>@endforeach</datalist>
<section class="camera-labels">
    <h3>{{ $selected['name'] }} <small>{{ count($selected['labels']) }} dari {{ $selected['id'] === 'nvr-150' ? 32 : 16 }} channel diberi label</small></h3>
    <form method="post" action="{{ route('nvr.labels', $selected['id']) }}">
        @csrf @method('PUT')
        <input type="hidden" name="label_device" value="{{ $selected['id'] }}">
        <p>Gunakan nama area yang sama untuk mengelompokkan kamera lintas NVR. Kosongkan kedua kolom untuk menghapus label.</p>
        <div class="label-workbench">
        <div><div class="camera-label-row"><strong>Channel</strong><strong>Nama kamera</strong><strong>Area / ruangan</strong></div>
        <div class="camera-label-list">
            @foreach(range(1, $selected['id'] === 'nvr-150' ? 32 : 16) as $ch)
                @php($label = old('label_device') === $selected['id'] ? old("labels.$ch", []) : ($selected['labels'][$ch] ?? []))
                @php($preview = $previewChannels->get($ch))
                <div class="camera-label-row" data-label-channel="{{ $ch }}" data-preview-url="{{ $preview[($preview['gridMain'] ?? false) ? 'mainUrl' : 'url'] ?? '' }}"
                     data-alternate-url="{{ $preview[($preview['gridMain'] ?? false) ? 'url' : 'mainUrl'] ?? '' }}">
                    <button type="button" class="preview-channel" aria-label="Lihat {{ $selected['name'] }} D{{ $ch }}">D{{ $ch }}</button>
                    <input aria-label="Nama D{{ $ch }}" name="labels[{{ $ch }}][name]" maxlength="60" value="{{ $label['name'] ?? '' }}" placeholder="Contoh: Pintu masuk">
                    <input aria-label="Area D{{ $ch }}" name="labels[{{ $ch }}][area]" list="known-areas" maxlength="60" value="{{ $label['area'] ?? '' }}" placeholder="Contoh: Resto Kals">
                </div>
            @endforeach
        </div>
        </div>
        <aside class="label-preview" data-label-preview data-device="{{ $selected['name'] }}">
            <strong data-preview-title>Pratinjau kamera</strong>
            <div data-preview-screen></div>
            <p data-preview-status role="status">Pilih channel atau kolom label untuk melihat kameranya.</p>
            <button type="button" data-preview-retry hidden>Coba lagi</button>
        </aside></div>
        <button type="submit" class="primary">Simpan nama dan area</button>
    </form>
</section>
@if($areas->isNotEmpty())
<details class="guide"><summary>Tombol area di Live View</summary>
    <p>Area tetap dapat dicari setelah tombolnya dihapus.</p>
    @foreach($areas as $area)
        @php($hidden = in_array(mb_strtolower($area), $hiddenAreas, true))
        <form class="area-button-setting" method="post" action="{{ route('settings.area-button') }}">
            @csrf @method('PUT')
            <input type="hidden" name="area" value="{{ $area }}"><input type="hidden" name="nvr" value="{{ $selected['id'] }}">
            <input type="hidden" name="visible" value="{{ $hidden ? 1 : 0 }}">
            <span>{{ $area }}</span><button type="submit">{{ $hidden ? 'Tampilkan tombol' : 'Hapus tombol' }}</button>
        </form>
    @endforeach
</details>
@endif
@else
<div class="page-head"><div><h2>Perangkat NVR</h2><p>Port HTTP digunakan untuk indeks dan unduhan rekaman. Port RTSP digunakan untuk video.</p></div><span class="total">{{ count($devices) }} NVR terdaftar</span></div>
<section aria-label="Konfigurasi perangkat">
<div class="device-list">
        @foreach($devices as $device)
        <details class="device" @if(($device['id'] === 'nvr-244' && !$device['configured'])) open @endif>
            <summary><span><strong>{{ $device['name'] }}</strong><small>{{ $device['model'] }} · {{ $device['host'] }}:{{ $device['http_port'] }} · RTSP {{ $device['rtsp_port'] }}</small></span><span class="badge">{{ $device['enabled'] ? 'Dikonfigurasi · cek tayangan' : 'Belum aktif' }}</span></summary>
            <a class="edit-labels" href="{{ route('settings.cameras', ['nvr' => $device['id']]) }}">Edit label kamera · {{ count($device['labels']) }} sudah diberi label</a>
            <form method="post" action="{{ route('nvr.update', $device['id']) }}" autocomplete="off">@csrf @method('PUT')
                <div class="fields">
                    <label>Nama / lokasi<input name="name" required maxlength="80" value="{{ $device['name'] }}"></label>
                    <label>Alamat NVR<input value="{{ $device['host'] }}" readonly></label>
                    <label>HTTP port<input name="http_port" type="number" min="1" max="65535" required value="{{ $device['http_port'] }}"></label>
                    <label>RTSP port<input name="rtsp_port" type="number" min="1" max="65535" required value="{{ $device['rtsp_port'] }}"><small>{{ $device['id'] === 'nvr-246' ? 'Port RTSP tercatat 8023. Cocokkan dengan menu Port NVR.' : 'Cocokkan dengan RTSP Port pada perangkat.' }}</small></label>
                    <label>Username NVR<input name="username" required maxlength="80" value="{{ $device['username'] }}" autocomplete="off"></label>
                    <label>Password NVR<input name="password" type="password" maxlength="128" autocomplete="new-password" placeholder="{{ $device['has_password'] ? 'Tersimpan; kosongkan untuk mempertahankan' : 'Isi langsung di PC ini' }}"></label>
                </div>
                <fieldset data-camera-selection>
                    <legend>Channel yang ditampilkan (bukan hasil deteksi online)</legend>
                    <div class="channel-selection-toolbar"><label><input type="checkbox" data-select-all> Pilih semua kamera</label><span data-selection-count role="status"></span></div>
                    <div class="channel-options">@for($ch = 1; $ch <= ($device['id'] === 'nvr-150' ? 32 : 16); $ch++)<label><input type="checkbox" name="channels[]" value="{{ $ch }}" @checked(in_array($ch, $device['channels'], true))>D{{ $ch }}</label>@endfor</div>
                    <small class="selection-hint">Pilih minimal satu kamera, lalu klik Simpan NVR. Kamera diputar sesuai halaman yang sedang dibuka.</small>
                </fieldset>
                <div class="form-actions"><input type="hidden" name="enabled" value="0"><label><input type="checkbox" name="enabled" value="1" @checked($device['enabled'])>Aktifkan tayangan melalui gateway</label><button type="submit" class="primary">Simpan NVR</button></div>
            </form>
            <form method="post" action="{{ route('nvr.reset', $device['id']) }}" class="reset-config" data-reset-nvr="{{ $device['host'] }}">@csrf @method('DELETE')
                <p>Reset hanya konfigurasi NVR ini di Sentra: nama dan port kembali ke awal, akun tersimpan dihapus, D1 dipilih, tayangan dinonaktifkan. Rekaman dan pengaturan perangkat tetap.</p>
                <button type="submit" class="danger-outline" disabled>Reset konfigurasi</button>
                <noscript>Aktifkan JavaScript untuk menggunakan reset dengan konfirmasi.</noscript>
            </form>
        </details>
        @endforeach
        </div>
<details class="guide"><summary>Menjalankan gateway dan memindahkan Sentra ke PC kantor</summary><p>Dari folder aplikasi Laravel, jalankan <code>php artisan sentra:nvr-gateway</code> pada terminal terpisah. PC harus dapat menjangkau NVR melalui LAN. Gateway hanya mendengarkan di loopback; browser mengambil video melalui otorisasi Sentra.</p><p>Gunakan Apache Laragon dengan document root <code>public</code> untuk uji beberapa kamera bersamaan. Server <code>artisan serve</code> Windows hanya untuk pemeriksaan awal dan dapat mengantrekan permintaan video.</p><p>Untuk PC lain, pindahkan source beserta dependensi dan MediaMTX melalui prosedur internal. Jangan mengganti APP_KEY pada database yang sudah berisi kredensial terenkripsi. Gunakan HTTPS bila diakses dari PC lain dan batasi akses ke perangkat ruang security.</p><p>Bila H.265 tidak didukung browser, evaluasi substream H.264 atau konversi gateway secara terpisah. Playback menggunakan izin baca rekaman pada akun NVR.</p></details>
</section>
@endif
@endsection
@section('scripts')
@if($selected)<script src="{{ asset('assets/hls.min.js') }}" defer></script>@endif
<script src="{{ asset('assets/nvr-settings.js') }}?v=20261214-live-profile" defer></script>
@endsection
