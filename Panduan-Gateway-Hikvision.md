# Panduan integrasi NVR kantor ke Sentra

## Integrasi lokal

Halaman **Live View** tersedia di `/nvr`, melalui menu Sentra setelah login. Enam alamat awal dari SADP: `10.10.20.244`, `.251`, `.254`, `.150`, `.245`, `.200`. Perangkat belum diaktifkan sampai akun dan channel disimpan oleh admin. Keberhasilan membuka web NVR tidak membuktikan RTSP atau video browser sudah berjalan.

Alur: **NVR → RTSP melalui LAN → MediaMTX pada PC Sentra → playlist/segmen melalui Laravel → browser**. Website memakai grid tetap 3×3 dengan paging, filter NVR dan detail main stream. Grid memakai substream. Channel terdaftar bukan hasil deteksi kamera online.

### Uji pertama di kantor

1. Sambungkan PC ke LAN CCTV dengan IP yang tidak bentrok. `.254` sudah dipakai NVR; jangan gunakan untuk laptop. Di luar LAN kantor, NVR memang tidak dapat diuji.
2. Jalankan Apache Laragon dengan document root `C:\laragon\www\sentra-cctv-laravel\public`. PHP 8.3 beserta ekstensi proyek diperlukan. `artisan serve` di Windows hanya untuk pemeriksaan awal: proses tunggal dapat mengantrekan permintaan beberapa video.
3. Login sebagai admin Sentra, buka **Pengaturan → Perangkat NVR**, isi akun baca/live-view perangkat `.244` langsung di form lokal, cocokkan RTSP port (terkonfirmasi 554 untuk `.244`), pilih **D1 saja**, aktifkan dan simpan. Password tidak perlu dikirim ke chat. Sentra menggunakan port HTTP untuk membaca indeks playback melalui ISAPI dan port RTSP untuk mengambil video.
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

Perintah `php artisan sentra:nvr-gateway --check` memeriksa konfigurasi MediaMTX **tanpa menarik kamera**. Live View dan Playback membaca video melalui gateway ini. Untuk memeriksa Playback, pilih satu channel dan cocokkan tanggal serta jam dengan timeline NVR. Pastikan akun NVR memiliki izin baca rekaman.
