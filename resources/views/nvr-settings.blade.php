@extends('settings-shell')
@section('settings-content')
<div class="page-head"><div><h2>Perangkat NVR</h2><p>Pilih perangkat untuk mengatur koneksi dan kamera.</p></div><span class="total">{{ count($devices) }} NVR terdaftar</span></div>
<section aria-label="Konfigurasi perangkat">
<datalist id="known-areas">@foreach($areas as $area)<option value="{{ $area }}"></option>@endforeach</datalist>
<div class="device-list">
        @foreach($devices as $device)
        @php($editingLabels = request('labels') === $device['id'] || old('label_device') === $device['id'])
        <details class="device" @if($editingLabels || ($device['id'] === 'nvr-244' && !$device['configured'])) open @endif>
            <summary><span><strong>{{ $device['name'] }}</strong><small>{{ $device['model'] }} · {{ $device['host'] }}</small></span><span class="badge">{{ $device['enabled'] ? 'Dikonfigurasi · cek tayangan' : 'Belum aktif' }}</span></summary>
            <details class="camera-labels" @if($editingLabels) open @endif>
                <summary>Nama kamera &amp; area <small>{{ count($device['labels']) }} channel diberi label</small></summary>
                <form method="post" action="{{ route('nvr.labels', $device['id']) }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="label_device" value="{{ $device['id'] }}">
                    <p>Gunakan area yang sama untuk mengelompokkan kamera lintas NVR. Kosongkan kedua kolom untuk menghapus label di Sentra.</p>
                    <div class="camera-label-row"><strong>Channel</strong><strong>Nama kamera</strong><strong>Area / ruangan</strong></div>
                    <div class="camera-label-list">
                        @foreach(range(1, $device['id'] === 'nvr-150' ? 32 : 16) as $ch)
                            @php($label = old('label_device') === $device['id'] ? old("labels.$ch", []) : ($device['labels'][$ch] ?? []))
                            <div class="camera-label-row">
                                <span>D{{ $ch }}</span>
                                <input aria-label="Nama D{{ $ch }}" name="labels[{{ $ch }}][name]" maxlength="60" value="{{ $label['name'] ?? '' }}" placeholder="Pintu masuk">
                                <input aria-label="Area D{{ $ch }}" name="labels[{{ $ch }}][area]" list="known-areas" maxlength="60" value="{{ $label['area'] ?? '' }}" placeholder="Resto Kals">
                            </div>
                        @endforeach
                    </div>
                    <button type="submit" class="primary">Simpan nama dan area</button>
                </form>
            </details>
            <form method="post" action="{{ route('nvr.update', $device['id']) }}" autocomplete="off">@csrf @method('PUT')
                <div class="fields">
                    <label>Nama / lokasi<input name="name" required maxlength="80" value="{{ $device['name'] }}"></label>
                    <label>Alamat NVR<input value="{{ $device['host'] }}" readonly></label>
                    <label>HTTP port<input name="http_port" type="number" min="1" max="65535" required value="{{ $device['http_port'] }}"></label>
                    <label>RTSP port<input name="rtsp_port" type="number" min="1" max="65535" required value="{{ $device['rtsp_port'] }}"><small>{{ $device['configured'] || $device['id'] === 'nvr-244' ? 'Cocokkan dengan menu Port NVR.' : '554 adalah nilai awal; belum diuji.' }}</small></label>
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
@endsection
@section('scripts')<script src="{{ asset('assets/nvr-settings.js') }}" defer></script>@endsection
