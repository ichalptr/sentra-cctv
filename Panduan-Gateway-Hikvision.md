# Panduan uji satu kamera Hikvision untuk Sentra

Disiapkan 31 Oktober 2026. Gateway dan NVR nyata belum dipasang atau diuji. Jangan menganggap demo sebagai bukti kesiapan produksi.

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
- Alamat `127.0.0.1` merujuk PC pengguna browser. Ini hanya untuk uji pada PC gateway, bukan untuk HRD dari komputer lain.

## 4. Sebelum dibuka untuk HRD/Manager

Login Laravel tidak otomatis melindungi gateway lain. Izin kamera di Sentra membatasi data dan halaman Sentra; tautan player tetap harus dilindungi gateway secara terpisah.

- Sediakan HTTPS dengan sertifikat tepercaya untuk Sentra dan player. Jangan melewati peringatan sertifikat atau mengirim password melalui HTTP jaringan.
- Tempatkan gateway di jaringan terbatas. Gunakan reverse proxy yang memeriksa sesi/izin kamera, atau integrasikan autentikasi HTTP/JWT MediaMTX dengan layanan otorisasi. Integrasi SSO gateway ini belum dibuat pada pilot ini.
- Lindungi seluruh playlist, segmen, dan endpoint video; jangan hanya halaman login atau HTML player. Uji URL video langsung melalui browser privat.
- Jika sementara memakai akun gateway terpisah, batasi per pengguna/per kanal dan cabut di kedua sistem. Logout atau penonaktifan akun Sentra saja belum mencabut sesi gateway tersebut.
- Batasi akses dari LAN/VPN dan firewall; jangan membuka port NVR, API manajemen gateway, database, atau panel Laragon ke internet.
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
