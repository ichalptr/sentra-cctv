<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#b1002c">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sentra</title>
    <link rel="stylesheet" href="{{ asset('assets/security.css') }}?v=technolife-20261031">
    <link rel="stylesheet" href="{{ asset('assets/technolife.css') }}?v=20261101-1">
</head>
<body>
    <aside class="sidebar" id="sidebar" aria-label="Navigasi utama">
        <a class="brand" href="#live" aria-label="Sentra, kembali ke pantauan"><span class="brand-symbol"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 8 3v6c0 5-5 8-8 10-3-2-8-5-8-10V6Z"/><path d="m8 12 3 3 5-6"/></svg></span><span><span class="brand-name">sentra<span>.</span></span><span class="brand-by">BY TECHNOLIFE</span></span></a>
        <p class="nav-group">RUANG PANTAU</p>
        <nav aria-label="Menu utama">
            <button data-page="live" class="active"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="13" height="12" rx="3"/><path d="m16 10 5-3v10l-5-3Z"/></svg>Pantauan langsung</button>
            @if($boot['permissions']['recordings'])<button data-page="recordings"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><path d="M7 3v18M17 3v18M3 8h4M3 16h4M17 8h4M17 16h4m-11-7 5 3-5 3Z"/></svg>Rekaman</button>@endif
            <button data-page="incidents"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 21V4m0 1c5-5 9 5 14 0v10c-5 5-9-5-14 0"/></svg>Catatan kejadian <span id="incident-count" class="nav-count">0</span></button>
            @if($boot['permissions']['manage'])
            <button data-page="backup"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 17a5 5 0 0 1-.5-10A7 7 0 0 1 18 6a5.5 5.5 0 0 1 1 11M12 11v10m-4-6 4-4 4 4"/></svg>Penyimpanan &amp; backup</button>
            <div class="sidebar-rule"></div><p class="nav-group">PREFERENSI</p>
            <button data-page="settings"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 3-1 3-3 1v4l-2 1 2 3 3 1 1 3h5l1-3 3-1 2-3-2-2V6l-3-1-1-2Z"/><circle cx="11.5" cy="11" r="3"/></svg>Pengaturan</button>
            <a href="{{ route('users.index') }}" class="text-button"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/></svg>Pengguna &amp; akses</a>
            @endif
        </nav>
        <div class="sidebar-bottom">
            <div class="help-box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 0 1 5 0c0 2-2.5 2-2.5 4m0 3h.01"/></svg><strong>Baru menggunakan Sentra?</strong><p>Pilih kamera untuk memperbesar tayangan. Gunakan Catatan kejadian untuk menandai hal yang perlu ditinjau.</p></div>
            <div class="org-mark"><span class="org-symbol"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 7h1m4 0h1M9 11h1m4 0h1M9 15h1m4 0h1M10 21v-3h4v3"/></svg></span><span><strong>Technolife</strong><small>Office monitoring</small></span></div>
        </div>
    </aside>
    <button id="menu-backdrop" class="menu-backdrop" aria-label="Tutup navigasi" hidden></button>
    <div class="app">
        <header class="topbar">
            <button id="mobile-menu" class="icon-btn mobile-menu" aria-label="Buka navigasi" aria-controls="sidebar" aria-expanded="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
            <div class="breadcrumb"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 10 9-7 9 7v11H3Z"/><path d="M9 21v-8h6v8"/></svg><span>/</span><span>Ruang pantau</span><span>/</span><strong id="breadcrumb-title">Pantauan langsung</strong></div>
            <div class="header-actions">
                <span class="mode-pill"><span class="dot"></span>{{ ($boot['cameraSetup']['enabled'] ?? false) ? 'PLAYER GATEWAY' : 'SUMBER UJI' }}</span>
                <div class="header-profile"><span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><span class="profile-text"><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->roleLabel() }}</small></span></div>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="text-button" type="submit">Keluar</button></form>
            </div>
        </header>
        <main>
            <div class="page-heading"><div><h1 id="page-title">Pantauan langsung</h1><p id="page-subtitle">Semua tayangan yang dapat Anda akses, dalam satu tampilan.</p></div><span class="date-clock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><time id="clock"></time></span></div>
            <div class="demo-notice"><span>{{ ($boot['cameraSetup']['enabled'] ?? false) ? 'Player kamera dikonfigurasi · periksa tayangan dan backup secara terpisah.' : ($boot['publicCamera'] ? 'Uji live publik tersedia · kamera perusahaan belum terhubung.' : 'Video contoh · bukan siaran langsung.') }}</span><button id="notification" class="text-button">Status koneksi</button></div>

            <section id="live-page" class="page" aria-label="Pemantauan kamera">
                <div class="stats" aria-label="Ringkasan akses Anda">
                    <div class="stat"><span class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="13" height="12" rx="3"/><path d="m16 10 5-3v10l-5-3Z"/></svg></span><div><p class="stat-label">Sumber terdaftar</p><strong class="stat-value">{{ count($boot['cameras']) + count($boot['publicCameras']) + (($boot['cameraSetup']['enabled'] ?? false) ? 1 : 0) }}</strong><p class="stat-note">Sesuai izin akun Anda</p></div></div>
                    <div class="stat"><span class="stat-icon green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="13" rx="2"/><path d="M8 22h8m-4-4v4"/></svg></span><div><p class="stat-label">Live publik</p><strong class="stat-value">{{ count($boot['publicCameras']) }}</strong><p class="stat-note">Sumber eksternal · untuk uji</p></div></div>
                    <div class="stat"><span class="stat-icon blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><path d="M7 3v18M17 3v18M3 8h4M3 16h4M17 8h4M17 16h4m-11-7 5 3-5 3Z"/></svg></span><div><p class="stat-label">Rekaman tersedia</p><strong class="stat-value">{{ count($boot['records']) }}</strong><p class="stat-note">Footage &amp; arsip yang diizinkan</p></div></div>
                    <div class="stat"><span class="stat-icon amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 21V4m0 1c5-5 9 5 14 0v10c-5 5-9-5-14 0"/></svg></span><div><p class="stat-label">Catatan kejadian</p><strong class="stat-value" id="summary-incident-count">{{ count($boot['incidents']) }}</strong><p class="stat-note">Tersimpan di server Sentra</p></div></div>
                </div>
                <div class="monitor-layout"><div class="monitor-primary">

                <div class="camera-toolbar">
                    <div class="tabs" id="camera-tabs"><button data-filter="all" class="selected">Semua ({{ count($boot['cameras']) + count($boot['publicCameras']) + (($boot['cameraSetup']['enabled'] ?? false) ? 1 : 0) }})</button>@if($boot['cameraSetup']['enabled'] ?? false)<button data-filter="gateway">Live perusahaan (1)</button>@endif
                    @if($boot['publicCamera'])<button data-filter="public">Live publik ({{ count($boot['publicCameras']) }})</button>@endif<button data-filter="available">Rekaman ({{ count(array_filter($boot['cameras'], fn ($c) => $c['online'])) }})</button><button data-filter="offline">Offline ({{ count(array_filter($boot['cameras'], fn ($c) => ! $c['online'])) }})</button></div>
                    <label class="search"><span class="sr-only">Cari kamera</span><input id="camera-search" placeholder="Cari kamera…" aria-label="Cari kamera"></label>
                    <button class="primary" id="quick-incident">Catat kejadian</button>
                </div>
                <div class="camera-view-options"><span>Footage di atas, livestream di area utama. Klik preview untuk membuka.</span><div class="view-switch" aria-label="Tampilan kamera"><button class="selected" id="grid-view" aria-label="Tampilan kotak">Kotak</button><button id="list-view" aria-label="Tampilan daftar">Daftar</button></div></div>
                <div id="camera-grid" class="camera-grid" aria-label="Footage dan livestream"></div>
                </div>
                <div class="right-column" aria-label="Informasi pemantauan">
                    <section class="panel source-panel"><div class="panel-head"><div><h2>Koneksi kantor</h2><p>Status konfigurasi Sentra</p></div><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 7.5h.01M7 17.5h.01M15 7.5h3M15 17.5h3"/></svg></div><div class="rail-body">
                        <span class="source-label">{{ ($boot['cameraSetup']['enabled'] ?? false) ? 'PLAYER DIKONFIGURASI' : 'BELUM TERHUBUNG' }}</span>
                        <p class="rail-title">{{ ($boot['cameraSetup']['enabled'] ?? false) ? $boot['cameraSetup']['name'] : 'Kamera perusahaan' }}</p>
                        <p>{{ ($boot['cameraSetup']['enabled'] ?? false) ? 'Alamat player tersedia. Pastikan gambar bergerak dan waktu kamera sesuai sebelum digunakan untuk pemantauan.' : 'Tayangan kantor akan tersedia setelah gateway Hikvision disiapkan dan akses kamera diberikan.' }}</p>
                        <div class="rail-source"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="13" height="12" rx="3"/><path d="m16 10 5-3v10l-5-3Z"/></svg><span>{{ count($boot['publicCameras']) }} sumber publik untuk uji</span></div>
                        @if($boot['permissions']['manage'])<button class="text-button" data-page="settings">Atur koneksi <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg></button>@endif
                    </div></section>
                    <section class="panel"><div class="panel-head"><h2>Catatan terbaru</h2><span class="tiny-badge">TERSIMPAN</span></div><div id="recent-incidents" class="activity-list"></div><div class="panel-link"><button class="text-button" data-page="incidents">Lihat semua catatan <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg></button></div></section>
                    <p class="quick-tip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-10h.01"/></svg><span>Footage adalah rekaman. Label live publik menunjukkan sumber tayangan, bukan jaminan koneksi selalu tersedia.</span></p>
                </div></div>
            </section>

            <section id="recordings-page" class="page" hidden>
                <div class="panel">
                    <div class="filters"><label>Kamera<select id="record-camera"><option value="all">Semua kamera</option></select></label><label>Tanggal<input id="record-date" type="date"></label><button class="secondary" id="reset-records">Reset</button></div>
                    <div class="table-wrap" tabindex="0" role="region" aria-label="Daftar rekaman, dapat digeser horizontal"><table><thead><tr><th>Kamera</th><th>Tanggal</th><th>Waktu rekam</th><th>Durasi</th><th>Catatan</th><th><span class="sr-only">Tindakan</span></th></tr></thead><tbody id="record-rows"></tbody></table></div>
                    <p class="help-text">Waktu MEVA mengikuti sumber; zona waktunya tidak diketahui. Rekaman lainnya memakai waktu contoh WIB.</p>
                </div>
            </section>

            <section id="incidents-page" class="page" hidden>
                <div class="panel"><div class="section-top"><h2>Daftar kejadian</h2><button id="new-incident" class="primary">Catat kejadian</button></div><div id="incident-list"></div></div>
            </section>

            @if($boot['permissions']['manage'])
            <section id="backup-page" class="page" hidden>
                <div class="panel"><div class="section-top"><div><h2>Backup rekaman</h2><p class="help-text" id="storage-summary">Memuat status penyimpanan…</p></div><button class="secondary" data-page="settings">Atur penyimpanan</button></div>
                <div class="storage-actions"><button class="primary" id="run-backup">Backup sekarang</button><button class="secondary" id="refresh-backup">Perbarui status</button></div>
                <p id="backup-result" class="form-note" role="status"></p><p id="scheduler-state" class="help-text"></p>
                <div id="archive-list"></div>
                <p class="help-text">File yang dicatat sebagai kejadian dikecualikan dari penghapusan backup otomatis. File asli di kamera/NVR/folder sumber tidak dihapus oleh Sentra.</p></div>
            </section>

            <section id="settings-page" class="page" hidden>
                <div class="setup-intro"><h2>Siapkan Sentra</h2><p>Mulai dari video uji, lalu ganti sumber dan tujuan ketika perangkat perusahaan siap.</p></div>
                <section class="panel setup-step"><h2><span class="step-number">1</span> Hubungkan kamera</h2>
                    <p class="help-text">Belum memiliki akses kamera? Lewati langkah ini dan gunakan video uji pada langkah 2.</p>
                    <form id="camera-setup-form"><label>Sumber tayangan<select name="enabled"><option value="0">Belum ada akses kamera perusahaan</option><option value="1">Sudah ada halaman player dari gateway</option></select></label>
                    <div id="camera-address-fields" hidden><div class="setup-fields"><label>Nama kamera<input name="name" value="Kamera 1" maxlength="80" required></label><label>Lokasi<input name="location" maxlength="80" placeholder="Contoh: Pintu masuk"></label></div>
                    <label>Alamat halaman player<input name="player_url" type="url" placeholder="http://192.168.1.20:8889/kamera1" maxlength="500"></label>
                    <p class="help-text">Gunakan halaman player WebRTC/HLS dari gateway, bukan IP kamera saja, RTSP, atau file .m3u8. Browser harus bisa mengakses alamat tersebut. Jangan masukkan password/token ke URL.</p><button type="button" class="secondary" id="preview-gateway">Uji tayangan</button></div>
                    <button class="primary">Simpan sumber kamera</button><p id="camera-setup-result" class="help-text" role="status"></p></form>
                    <details class="connection-help"><summary>Kamera saya memakai RTSP atau DVR/NVR</summary><p>Kamera/DVR → gateway video (misalnya Frigate/MediaMTX) → halaman player → Sentra. Teknisi menyiapkan koneksi dan login di gateway terlebih dahulu. Mengisi halaman ini tidak memasang gateway atau merekam siaran secara otomatis.</p><a href="https://mediamtx.org/docs/read/web-browsers" target="_blank" rel="noopener">Contoh halaman player gateway ↗</a></details>
                </section>
                <form id="storage-setup-form">
                    <section class="panel setup-step"><h2><span class="step-number">2</span> Pilih folder rekaman</h2>
                        <label>Sumber file<select name="source"><option value="demo">Video uji bawaan — langsung bisa dicoba</option><option value="folder">Folder MP4 dari kamera/NVR/gateway</option></select></label>
                        <div id="source-folder-fields" hidden><label>Folder rekaman di komputer server<input name="source_path" placeholder="D:\Rekaman\Kamera1" maxlength="500"></label><label>Nama kamera untuk arsip<input name="camera_name" value="Kamera 1" required maxlength="80"></label><p class="help-text">Pilih folder untuk satu kamera. Folder jaringan harus sudah dipasang dan dapat dibaca komputer Laragon. Gunakan segmen MP4 yang sudah ditutup oleh perekam. File yang berubah dalam 60 detik terakhir ditunda. Waktu yang ditampilkan mengikuti waktu perubahan file, bukan waktu kejadian kamera.</p></div>
                        <p class="help-text">Perekaman dilakukan kamera/NVR/gateway. Sentra mengambil file yang tersedia, bukan merekam dari halaman player. MP4 H.264 paling mudah diputar browser.</p>
                    </section>
                    <section class="panel setup-step"><h2><span class="step-number">3</span> Tentukan backup</h2>
                        <label>Tujuan salinan<select name="destination"><option value="test">Folder uji lokal — untuk mencoba alur</option><option value="folder">Folder disk lain / NAS yang sudah terpasang</option></select></label>
                        <label id="destination-folder-field" hidden>Folder tujuan di komputer server<input name="destination_path" placeholder="E:\BackupCCTV" maxlength="500"></label>
                        <p class="form-note">Folder uji lokal adalah salinan pada komputer yang sama dan belum melindungi dari kerusakan disk. Untuk operasional, pilih media penyimpanan terpisah. Sentra tidak dapat memastikan dua folder berada pada perangkat fisik yang berbeda.</p>
                        <div class="setup-fields"><label>Simpan backup selama<select name="retention"><option value="7">7 hari</option><option value="14">14 hari</option><option value="30" selected>30 hari</option><option value="60">60 hari</option><option value="90">90 hari</option></select></label><label>Frekuensi backup<select name="interval"><option value="5">Setiap 5 menit</option><option value="15" selected>Setiap 15 menit</option><option value="60">Setiap jam</option><option value="1440">Sekali sehari</option></select></label><label id="daily-schedule-field" hidden>Jadwal harian (WIB)<input name="schedule" type="time" value="02:00" required></label></div>
                        <label class="checkbox-label"><input name="automatic" type="checkbox"> Jalankan backup otomatis sesuai jadwal</label>
                        <p class="help-text">Jadwal hanya bekerja saat komputer menyala, folder tersedia, dan penjadwal Sentra aktif. Retensi hanya menghapus salinan milik Sentra yang tidak memiliki catatan kejadian.</p>
                        <button class="primary">Periksa folder &amp; simpan</button><p id="storage-setup-result" class="help-text" role="status"></p>
                    </section>
                </form>
            </section>
            @endif
        </main>
        <footer class="footer"><span>© {{ now()->year }} Technolife <span>/</span> Sentra CCTV</span><span>Akses terproteksi · Data tersimpan di server Sentra</span></footer>
    </div>
    <dialog id="modal" aria-labelledby="modal-title"><div class="modal-top"><h2 id="modal-title"></h2><button id="close-modal" class="icon-btn" aria-label="Tutup dialog">✕</button></div><div id="modal-body"></div></dialog>
    <div id="toast" role="status"></div>
    <script>window.SENTRA_BOOT = {{ Illuminate\Support\Js::from($boot) }};</script>
    <script type="module" src="{{ asset('assets/app.js') }}?v=sites-ui-20261101-1"></script>
</body>
</html>
