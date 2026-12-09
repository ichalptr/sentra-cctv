# Sentra — retensi rekaman dan monitoring lokal ruang security

## Live View dan Playback

- Live view enam NVR kini tersedia melalui menu **Live View** (`/nvr`): `10.10.20.244`, `.251`, `.254`, `.150`, `.245`, `.200`. Pilihan channel, akun terenkripsi, izin per kamera, grid 3×3, paging dan detail main stream sudah diimplementasikan. Perangkat tetap nonaktif sampai admin memasukkan akun langsung di form lokal.
- Jalankan gateway dengan `php artisan sentra:nvr-gateway` di terminal terpisah, atau `tools\Mulai-NVR.ps1`. MediaMTX 1.21.3 berada di `tools/mediamtx/mediamtx.exe`; binary tidak masuk Git dan harus ikut disalin secara terpisah saat pindah PC. Untuk live view beberapa kamera, gunakan **Apache Laragon dengan document root `public`**. `artisan serve` Windows hanya untuk pemeriksaan awal, karena permintaan video bisa mengantre.
- Playlist dan segmen video dilindungi sesi/izin Laravel; gateway loopback memakai autentikasi internal. Konfigurasi gateway privat dibuat saat berjalan, kredensial NVR tidak dikirim ke browser. Perubahan konfigurasi dapat memutus tayangan sementara.
- Target retensi tetap 30–60 hari dengan **tanpa tambahan HDD**, sesuai batasan terbaru. H.265+ `.244` sudah diaktifkan pengguna. Integrasi live view ini tidak mengompresi ulang arsip atau mengubah pengaturan perekaman NVR. Penghematan dan kualitas rekaman harus diukur melalui uji konfigurasi perangkat; target hari belum dijamin.

Langkah setup, pemindahan PC, batas codec dan uji penerimaan ada di [Panduan-Gateway-Hikvision.md](Panduan-Gateway-Hikvision.md).

## Ruang lingkup aktif — 9 November 2026

Tujuan utama adalah memperpanjang ketersediaan rekaman CCTV kantor dari sekitar 14 hari menjadi 30–60 hari, sambil menjaga detail yang dibutuhkan untuk bukti kejadian. Sentra digunakan secara lokal di ruang security. Akses remote dari luar kantor dan penyediaan akses untuk PC HRD/Manager di luar ruang security dikeluarkan dari ruang lingkup aktif.

Data awal dari pengguna: sekitar 8–9 NVR, rata-rata 16 kamera per NVR, total kapasitas sekitar 4 TB per NVR, dan retensi teramati sekitar 14 hari. Angka backup 139 GB per kamera per hari belum terkonfirmasi durasi maupun cakupannya, sehingga tidak dijadikan nilai konfigurasi atau dasar pembelian perangkat.

### Diagnosis retensi sebelum mengubah perangkat

1. Periksa satu NVR: model/firmware, kapasitas terpakai dan kosong, kesehatan HDD, pengaturan overwrite/penghapusan berdasarkan umur, serta tanggal rekaman paling lama pada beberapa channel. Pastikan 14 hari disebabkan ruang penuh atau kebijakan penghapusan; penanganannya berbeda.
2. Ukur data rekaman unik untuk satu kamera pada rentang tepat 24 jam. Catat tanggal/jam mulai dan akhir, jumlah serta ukuran file, codec, resolusi, FPS, bitrate dan jadwal perekaman. Folder backup yang berisi duplikasi atau beberapa hari tidak dapat dianggap konsumsi harian.
3. Ukur total GB/hari pada NVR dan variasinya selama beberapa hari. Optimasi harus mengenai stream yang benar-benar direkam, bukan hanya substream untuk live view browser.
4. Uji perubahan yang didukung model pada satu channel: codec, bitrate/VBR, FPS atau jadwal. Nilai kembali detail wajah/objek, gerakan, dan kondisi malam. Perekaman berbasis kejadian hanya dipilih bila hilangnya rekaman di luar kejadian dapat diterima untuk area tersebut.
5. Bila target tetap tidak tercapai dengan kualitas yang diterima, hitung tambahan kapasitas efektif dan cocokkan batas HDD/bay dengan model NVR. Backup terpisah menjaga ketersediaan bukti; menyalin semua rekaman ke disk yang sama tidak menambah kapasitas fisik.

### Dua skenario sementara, bukan hasil pengukuran

Satuan tabel menggunakan GB/TB desimal, dengan 1 TB = 1.000 GB. Kebutuhan belum memasukkan cadangan ruang, overhead, pertumbuhan, atau variasi scene.

| Asumsi per NVR | Volume harian | Kebutuhan 30 hari | Kebutuhan 60 hari |
| --- | ---: | ---: | ---: |
| 4 TB benar-benar penuh setelah 14 hari | sekitar 286 GB | sekitar 8,6 TB | sekitar 17,1 TB |
| 16 kamera masing-masing benar-benar 139 GB/24 jam | 2.224 GB | 66,72 TB | 133,44 TB |

Skenario kedua hanya bertahan sekitar 1,8 hari pada 4 TB, sehingga belum konsisten dengan retensi 14 hari. Skenario pertama menyiratkan rata-rata sekitar 17,9 GB per kamera per hari bila 16 kamera menyumbang merata. Jangan menyamaratakan laju satu kamera ke seluruh channel sebelum diukur.

Jika kapasitas efektif tetap sama dan laju pertama benar, target 30 hari memerlukan pengurangan volume sekitar 53%; target 60 hari sekitar 77%. Angka tersebut merupakan kebutuhan matematis, bukan jaminan penghematan codec atau rekomendasi langsung menurunkan kualitas sebesar itu.

### Batas akses lokal

Jumlah PC ruang security belum diputuskan. Untuk satu PC, aplikasi dan player dapat tetap terikat ke loopback (`127.0.0.1`), sementara PC mengakses NVR melalui LAN. Untuk beberapa PC, IT perlu membatasi akses ke perangkat ruang security melalui segmentasi jaringan dan firewall; akses ke seluruh subnet kantor saja belum membuktikan pembatasan satu ruangan. Login dan izin akun tetap digunakan. Tidak ada kebutuhan akses dari internet, cloud relay, port forwarding, atau VPN remote dalam ruang lingkup baru.

Ini adalah perubahan ruang lingkup proyek. Firewall, VLAN, konfigurasi NVR, akun yang sudah ada, serta deployment demo lama belum diubah oleh pembaruan dokumentasi ini. Pembatasan fisik/jaringan ruang security masih harus diverifikasi pada instalasi kantor.

### Peran aplikasi saat ini

Sentra menampilkan live view dan playback dari rekaman NVR melalui LAN. Playback membaca rekaman tertua per channel dari indeks Hikvision. Pengaturan retensi dan kompresi rekaman dilakukan melalui antarmuka NVR.

Rujukan: [Hikvision — parameter main stream dan substream](https://enpinfo.hikvision.com/hkwsen/unzip/20230410194813_20373_doc/GUID-784D17BC-AEA5-4AB1-A257-F1C3FD4C1B53.html), [Dahua — aturan penghapusan berdasarkan umur](https://dahuatech.zendesk.com/hc/en-gb/articles/35035137123986-How-to-Set-Recording-Storage-Duration-on-NVR). Menu dan kemampuan harus diverifikasi pada model/firmware yang digunakan.

## Menjalankan di Laragon dan VS Code

1. Buka folder `C:\laragon\www\sentra-cctv-laravel` di VS Code.
2. Melalui terminal Laragon pada folder tersebut, jalankan:

```powershell
php artisan serve --host=127.0.0.1 --port=8010
```

3. Buka `http://127.0.0.1:8010`.
4. Saat pertama kali dibuka, buat akun administrator sendiri. Tidak ada email/password bawaan. Setup hanya diizinkan melalui localhost dan ditutup setelah akun pertama dibuat.

VS Code juga menyediakan task **Sentra Laravel: jalankan**. Tidak perlu npm build: frontend menggunakan Blade dengan aset CSS/JavaScript yang sudah ada. Composer dan dependensi PHP sudah dipasang.

Cache konfigurasi, route, dan view telah diaktifkan untuk mempercepat percobaan. Setelah mengubah `.env`, konfigurasi, atau route, jalankan `php artisan optimize:clear`, kemudian `php artisan optimize` bila ingin mengaktifkan cache kembali. Untuk menjalankan automated test setelah cache aktif, jalankan `php artisan config:clear` terlebih dahulu agar database pengujian di memori digunakan.

Untuk Apache Laragon, virtual host harus mengarah ke **`C:\laragon\www\sentra-cctv-laravel\public`**, bukan root proyek. Jangan menyajikan root Laravel menggunakan web server generik karena `.env`, database, dan source harus berada di luar document root. Root `.htaccess` memblokir akses source pada Apache dengan mod_rewrite; untuk tes sementara, cara yang disarankan tetap `artisan serve` di atas.

## Pengguna dan keamanan (31 Oktober 2026)

- Buka **Pengguna & akses** sebagai Administrator IT untuk mengelola akun petugas yang diizinkan menggunakan PC ruang security, memilih kamera, memberi izin rekaman, mengganti password, atau menonaktifkan akun. Pilihan peran HRD/Manager dari versi sebelumnya masih ada dan tidak otomatis memberikan izin mengakses dari luar ruang security. Tinjau akun yang sudah ada bersama IT.
- Pengaturan dan manajemen pengguna hanya untuk admin. Laravel memeriksa izin kamera, playback, playlist, dan segmen video. Tanpa penugasan kamera, akun baru tidak mendapatkan tayangan.
- Perubahan akun mencabut sesi Laravel pengguna; perubahan akun sendiri meminta login ulang. Sesi kedaluwarsa setelah 120 menit tanpa permintaan ke server (`SESSION_LIFETIME=120`); pemeriksaan kamera pada tab pantauan yang terlihat memperbarui aktivitas sesi. Cookie sesi berakhir saat browser ditutup (fitur pemulihan sesi browser dapat mempertahankan cookie). Tidak ada pendaftaran publik atau password bawaan.
- Log keamanan mencatat login, perubahan akses, penolakan admin, mutasi data, dan permintaan playback. Log bukan rekaman seluruh aktivitas player gateway. Reset password dilakukan admin; pemulihan lewat email dan MFA belum tersedia.
- Login menggunakan hash password, CSRF, pembatasan percobaan login, sesi terenkripsi di database, cookie HttpOnly/SameSite, dan respons privat tanpa cache. Ini bukan hasil audit keamanan produksi.
- HTTP localhost untuk uji pada satu PC. Jika memakai beberapa PC ruang security, siapkan HTTPS tepercaya untuk aplikasi dan gateway, set `APP_URL` ke alamat HTTPS dan `SESSION_SECURE_COOKIE=true`, lalu bangun ulang cache konfigurasi. Batasi akses jaringan ke PC ruang security yang disetujui IT; document root tetap `public`. Akses remote dari luar kantor dibatalkan.
- Laravel memeriksa sesi dan izin untuk setiap playlist dan segmen yang diteruskan dari gateway. MediaMTX mendengarkan di loopback.

## Uji otomatis

```powershell
php artisan test
node --test tests/Unit/nvr-expansion.test.js
```
