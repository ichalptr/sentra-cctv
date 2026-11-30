# Panduan integrasi NVR kantor ke Sentra

## Integrasi lokal — 17 November 2026

Halaman **NVR kantor** tersedia di `/nvr`, melalui menu Sentra setelah login. Enam alamat awal dari SADP: `10.10.20.244`, `.251`, `.254`, `.150`, `.245`, `.200`. Perangkat belum diaktifkan sampai akun dan channel disimpan oleh admin. Keberhasilan membuka web NVR tidak membuktikan RTSP atau video browser sudah berjalan.

Alur: **NVR → RTSP melalui LAN → MediaMTX pada PC Sentra → playlist/segmen melalui Laravel → browser**. Website memakai grid tetap 2×2 dengan paging, filter NVR dan detail main stream. Grid memakai substream. Channel terdaftar bukan hasil deteksi kamera online.

### Uji pertama di kantor

1. Sambungkan PC ke LAN CCTV dengan IP yang tidak bentrok. `.254` sudah dipakai NVR; jangan gunakan untuk laptop. Di luar LAN kantor, NVR memang tidak dapat diuji.
2. Jalankan Apache Laragon dengan document root `C:\laragon\www\sentra-cctv-laravel\public`. PHP 8.3 beserta ekstensi proyek diperlukan. `artisan serve` di Windows hanya untuk pemeriksaan awal: proses tunggal dapat mengantrekan permintaan beberapa video.
3. Login sebagai admin Sentra, buka **NVR kantor**, isi akun baca/live-view perangkat `.244` langsung di form lokal, cocokkan RTSP port (terkonfirmasi 554 untuk `.244`), pilih **D1 saja**, aktifkan dan simpan. Password tidak perlu dikirim ke chat. HTTP port disimpan sebagai inventaris, bukan port video.
4. Dari terminal Laragon di folder aplikasi, jalankan `php artisan sentra:nvr-gateway`. Alternatif launcher: `tools\Mulai-NVR.ps1`. Biarkan terminal berjalan. `Ctrl+C` menghentikan gateway; belum ada layanan autostart.
5. Buka kembali `/nvr`, periksa gambar bergerak, lokasi dan timestamp. “Video aktif” hanya menandakan waktu pemutar bertambah, bukan bukti delay tertentu. Uji **Detail**, pindah halaman dan pemulihan dengan **Coba lagi** setelah koneksi terputus.
6. Jika gagal, cek dari PC kantor: `Test-NetConnection 10.10.20.244 -Port 554`. Jika port tersambung, periksa akun/hak live-view, channel dan codec. Port terbuka belum membuktikan autentikasi RTSP berhasil.
7. Ulangi satu channel per NVR, verifikasi RTSP port masing-masing (554 masih nilai awal untuk lima lainnya), baru tambah channel bertahap. NVR `.150` menyediakan pilihan sampai D32; yang lain D16. Kapasitas decoder PC, bandwidth keluar NVR dan jaringan belum diuji.
8. Akun non-admin hanya menerima channel yang diberikan lewat **Pengguna & akses**. Uji juga penolakan URL playlist/segmen menggunakan akun tanpa izin.

Substream `.244` sebelumnya memakai H.265. MediaMTX memaketkan video, **tidak otomatis mengubah H.265 ke H.264**. Bila browser tidak dapat memutar, uji substream H.264 pada satu kamera atau rancang transcoding setelah mengukur kemampuan PC. Main stream H.265/H.265+ untuk rekaman tidak perlu diubah demi uji monitoring. Detail main stream tetap bergantung dukungan codec browser.

### Gateway, penyimpanan akun dan pemindahan PC

- Paket lokal memakai MediaMTX 1.21.3 di `tools/mediamtx/mediamtx.exe` (binary tidak masuk Git). Dapat memakai `--binary=...` untuk lokasi lain. Salin binary dan LICENSE melalui prosedur internal saat memindahkan aplikasi.
- Pengaturan NVR disimpan di `workspace_settings`; password dienkripsi dengan APP_KEY Laravel. Browser menerima URL Laravel tanpa kredensial NVR. Backup database dan APP_KEY secara privat; kehilangan/mengganti APP_KEY membuat kredensial lama tidak terbaca.
- Gateway HLS hanya mendengarkan `127.0.0.1:8898` dengan autentikasi internal. Playlist dan semua segmen melewati pemeriksaan login, akun aktif, channel aktif dan izin kamera Laravel. Jangan mem-publish port 8898 langsung ke jaringan.
- Saat berjalan, gateway membutuhkan konfigurasi sumber berisi kredensial di `storage/app/private/nvr-gateway/mediamtx.yml`. Command membatasi folder Windows ke akun yang menjalankannya dan SYSTEM, tidak mencetak log sumber, serta menghapus konfigurasi saat berhenti normal. Jika proses dimatikan paksa, file privat dapat tertinggal. Jangan menyalin folder tersebut ke paket publik.
- Perubahan konfigurasi dimuat ulang sekitar 5 detik dan dapat memutus stream yang sedang berjalan; gunakan **Coba lagi**. Hanya satu gateway boleh berjalan. Sumber diambil sesuai permintaan, dan gateway tidak merekam ulang ke disk.
- Untuk pindah PC, gunakan source dan dependensi proyek, binary gateway, konfigurasi `.env` privat dan database yang sesuai; pastikan path database/storage benar pada PC tujuan. APP_KEY harus sama bila membawa database dengan data terenkripsi. Hentikan aplikasi sebelum menyalin database SQLite. Jangan menyalin hanya folder `public`.
- Untuk browser pada PC yang sama, loopback dapat dipakai. Untuk PC security lain, gunakan HTTPS Sentra dan pembatasan jaringan/firewall sesuai kebijakan kantor. Binding loopback gateway bukan pembatasan akses seluruh website. Integrasi ini tidak membuka firewall atau mengaktifkan akses internet.

Perintah `php artisan sentra:nvr-gateway --check` memeriksa konfigurasi MediaMTX **tanpa menarik kamera**. Pengujian aplikasi otomatis dan konfigurasi lokal sudah dapat dijalankan; tayangan NVR nyata menunggu koneksi LAN kantor dan akun yang dimasukkan secara lokal. Integrasi ini hanya live view: playback asli, telemetry retensi dan perubahan konfigurasi perekaman NVR belum diimplementasikan. Uji H.265+ retensi berlangsung terpisah.

---

## Arsip pilot iframe — 31 Oktober 2026

Bagian berikut adalah rancangan pilot lama dengan akun gateway terpisah. Untuk integrasi enam NVR gunakan langkah `/nvr` di atas, bukan iframe atau konfigurasi manual di bawah.

Disiapkan 31 Oktober 2026. Gateway dan NVR nyata belum dipasang atau diuji. Jangan menganggap demo sebagai bukti kesiapan produksi.

Perubahan ruang lingkup 9 November 2026: Sentra diprioritaskan untuk memperpanjang retensi dan digunakan lokal di ruang security. Panduan gateway ini hanya untuk tampilan browser lokal; menjalankan gateway atau menurunkan kualitas substream tidak otomatis memperpanjang rekaman asli di HDD NVR. Diagnosis dan optimasi retensi dijelaskan dalam README.

## 1. Siapkan bersama IT

- Catat model dan firmware NVR, alamat IP LAN, port RTSP, kanal kamera, serta codec substream.
- Siapkan akun NVR khusus baca/live view, bukan akun administrator. Simpan password di server gateway, jangan kirim melalui chat, masukkan ke Sentra, atau commit ke Git.
- Pastikan PC gateway dapat menjangkau NVR pada jaringan yang diizinkan. Jangan melakukan port-forward NVR ke internet.
- Mulai dengan satu kanal, substream H.264, dan audio dimatikan jika tidak diperlukan. Kapasitas 8–9 NVR belum diuji; jumlah kamera aktif dan pengguna lebih menentukan beban.

## 2. Uji lokal pada PC gateway

Unduh paket Windows dari [rilis resmi MediaMTX](https://github.com/bluenviron/mediamtx/releases). Ekstrak di folder tersendiri di luar document root Laragon. Gunakan konfigurasi bawaan versi yang dipasang sebagai acuan.

Contoh berikut untuk pilot HLS pada PC yang sama saja. Ganti seluruh nilai `GANTI_...` secara lokal sebelum dijalankan. Akun penonton gateway harus berbeda dari akun NVR. Lindungi file konfigurasi dengan izin NTFS untuk administrator dan akun layanan saja.

```yaml
logLevel: warn
api: false
metrics: false
pprof: false
playback: false
rtsp: false
rtmp: false
webrtc: false
srt: false
moq: false
hls: true
hlsAddress: 127.0.0.1:8888
hlsAllowOrigins: ['http://127.0.0.1:8888']
authMethod: internal
authInternalUsers:
  - user: GANTI_AKUN_PENONTON
    pass: GANTI_PASSWORD_PENONTON_PANJANG_UNIK
    ips: ['127.0.0.1/32', '::1/128']
    permissions:
      - action: read
        path: nvr01_ch01
paths:
  nvr01_ch01:
    source: rtsp://GANTI_AKUN_NVR:GANTI_PASSWORD_NVR@GANTI_IP_NVR:554/Streaming/Channels/102
    sourceOnDemand: true
    rtspTransport: tcp
```

Jika kredensial berisi karakter khusus, lakukan URL-encoding pada bagian username/password sumber RTSP. Jangan menaruh kredensial dalam URL yang diberikan kepada pengguna.

Jalankan `mediamtx.exe mediamtx.yml` dari folder gateway. Buka `http://127.0.0.1:8888/nvr01_ch01/` pada PC itu. Pemutar dapat terbuka sebelum autentikasi video; pastikan isi videonya tetap menolak akses tanpa akun gateway.

Contoh Hikvision `/Streaming/Channels/101` adalah main stream kanal 1; `102` substream kanal 1. Periksa pada model/firmware sendiri. MediaMTX tidak otomatis mentranskode H.265 menjadi H.264.

## 3. Masukkan ke Sentra Laravel

- Masuk sebagai Administrator IT.
- Buka Pengaturan → Hubungkan kamera.
- Isi **halaman player** seperti `http://127.0.0.1:8888/nvr01_ch01/`, bukan RTSP atau file `.m3u8`. Versi Laravel memakai iframe player gateway.
- Verifikasi login gateway, gambar bergerak, timestamp, pemulihan setelah putus, dan penolakan akses pengguna yang tidak berhak.
- Alamat `127.0.0.1` merujuk PC pengguna browser. Ini untuk penggunaan pada PC gateway itu sendiri; PC security lain memerlukan rancangan jaringan dan kontrol akses terpisah.

## 4. Jika dipakai beberapa PC di ruang security

Login Laravel tidak otomatis melindungi gateway lain. Izin kamera di Sentra membatasi data dan halaman Sentra; tautan player tetap harus dilindungi gateway secara terpisah.

- Sediakan HTTPS dengan sertifikat tepercaya untuk Sentra dan player. Jangan melewati peringatan sertifikat atau mengirim password melalui HTTP jaringan.
- Tempatkan gateway di jaringan terbatas. Gunakan reverse proxy yang memeriksa sesi/izin kamera, atau integrasikan autentikasi HTTP/JWT MediaMTX dengan layanan otorisasi. Integrasi SSO gateway ini belum dibuat pada pilot ini.
- Lindungi seluruh playlist, segmen, dan endpoint video; jangan hanya halaman login atau HTML player. Uji URL video langsung melalui browser privat.
- Jika sementara memakai akun gateway terpisah, batasi per pengguna/per kanal dan cabut di kedua sistem. Logout atau penonaktifan akun Sentra saja belum mencabut sesi gateway tersebut.
- Batasi akses melalui segmentasi jaringan/firewall ke PC ruang security yang diizinkan. Seluruh LAN kantor belum tentu hanya mencakup ruang security. Akses remote dari luar kantor tidak termasuk ruang lingkup; jangan membuka port NVR, API manajemen gateway, database, atau panel Laragon ke internet.
- Document root Laravel harus `public`. Atur `APP_DEBUG=false`, secure cookie pada HTTPS, batas sesi, backup database, dan pemutakhiran keamanan. Jangan mengubah secure cookie menjadi false untuk mengatasi salah konfigurasi HTTPS produksi.
- Hanya admin yang membuat akun dan memberi izin kamera. Tidak ada pendaftaran publik.

## 5. Checklist penerimaan satu kamera

- [ ] Penonton yang diizinkan melihat gambar bergerak dan lokasi yang benar.
- [ ] Pengguna tanpa izin ditolak di Sentra dan gateway, termasuk URL video langsung.
- [ ] Akun yang dinonaktifkan kehilangan akses setelah sesi dicabut di semua lapisan.
- [ ] Jeda diukur dengan jam kamera yang sinkron, bukan hanya indikator LIVE.
- [ ] Putus jaringan dan pemulihan diuji tanpa menganggap gambar lama sebagai kondisi terkini.
- [ ] Password NVR tidak muncul di HTML, JavaScript, localStorage, URL browser, atau log aplikasi.
- [ ] Playback arsip dan backup diuji terpisah. Video live tidak berarti rekaman sudah tersalin.
- [ ] Beban CPU, jaringan, disk, dan jumlah pengguna diukur sebelum menambah kanal.

## Rujukan

- [Instalasi MediaMTX](https://mediamtx.org/docs/kickoff/install)
- [Konfigurasi MediaMTX](https://mediamtx.org/docs/references/configuration-file)
- [Autentikasi gateway](https://mediamtx.org/docs/features/authentication)
- [Player browser](https://mediamtx.org/docs/read/web-browsers)
- [Format RTSP Hikvision](https://supportusa.hikvision.com/support/solutions/articles/17000129064-how-do-i-get-my-rtsp-stream-)
