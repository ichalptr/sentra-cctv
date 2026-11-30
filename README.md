# Sentra — retensi rekaman dan monitoring lokal ruang security

## Pembaruan integrasi kantor — 17 November 2026

- Live view enam NVR kini tersedia melalui menu **NVR kantor** (`/nvr`): `10.10.20.244`, `.251`, `.254`, `.150`, `.245`, `.200`. Pilihan channel, akun terenkripsi, izin per kamera, grid 2×2, paging dan detail main stream sudah diimplementasikan. Perangkat tetap nonaktif sampai admin memasukkan akun langsung di form lokal.
- Jalankan gateway dengan `php artisan sentra:nvr-gateway` di terminal terpisah, atau `tools\Mulai-NVR.ps1`. MediaMTX 1.21.3 berada di `tools/mediamtx/mediamtx.exe`; binary tidak masuk Git dan harus ikut disalin secara terpisah saat pindah PC. Untuk live view beberapa kamera, gunakan **Apache Laragon dengan document root `public`**. `artisan serve` Windows hanya untuk pemeriksaan awal, karena permintaan video bisa mengantre.
- Playlist dan segmen video dilindungi sesi/izin Laravel; gateway loopback memakai autentikasi internal. Konfigurasi gateway privat dibuat saat berjalan, kredensial NVR tidak dikirim ke browser. Perubahan konfigurasi dapat memutus tayangan sementara.
- Pemeriksaan lokal: 80 tes Laravel / 482 assertions lolos, konfigurasi diterima MediaMTX tanpa menarik kamera, dan grid/filter/detail diperiksa menggunakan fixture UI terpisah. **RTSP nyata, codec browser, delay serta beban banyak kamera belum tervalidasi**; laptop sedang di luar LAN kantor. Uji D1 `.244` dahulu saat tersambung LAN, kemudian satu channel tiap NVR.
- Target retensi tetap 30–60 hari dengan **tanpa tambahan HDD**, sesuai batasan terbaru. H.265+ `.244` sudah diaktifkan pengguna. Integrasi live view ini tidak mengompresi ulang arsip atau mengubah pengaturan perekaman NVR. Penghematan dan kualitas rekaman harus diukur melalui uji konfigurasi perangkat; target hari belum dijamin.

Langkah setup, pemindahan PC, batas codec dan uji penerimaan ada di [Panduan-Gateway-Hikvision.md](Panduan-Gateway-Hikvision.md). Keterangan pilot iframe pada bagian lama dokumen hanya berlaku untuk jalur pilot tersebut, bukan jalur `/nvr` yang baru.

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

Prioritas pengembangan adalah inventaris dan kesehatan penyimpanan per NVR, retensi aktual dibanding target, pengukuran GB/hari, hasil uji optimasi, pencarian rekaman, dan perlindungan bukti kejadian. Monitoring lokal menjadi fitur pendukung. Fitur kapasitas/retensi yang sudah ada hanya mengelola salinan backup Sentra; belum membaca atau mengubah retensi asli NVR. Pengaturan asli tetap melalui antarmuka perangkat sampai integrasi model tersebut dibuat dan diuji.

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

## Fitur yang sudah dimigrasikan

- Laravel 13, Blade, dan JavaScript pemutar yang digunakan sebelumnya.
- Setup administrator, login, logout, session, CSRF, dan pembatasan percobaan login.
- Data kamera di database.
- Catatan insiden, posisi klip, kebijakan retensi, dan rencana koneksi server tersimpan di database.
- Video dilayani melalui route yang memerlukan login dan mendukung byte-range untuk seek.
- Validasi kamera, record, timestamp, URL, dan kebijakan penyimpanan di server.

SQLite digunakan untuk percobaan mandiri pada `database/database.sqlite`. `.env` memiliki kunci aplikasi unik; jangan membagikannya atau memasukkannya ke Git. Data SQLite juga tidak masuk Git. Untuk memakai MySQL, buat database baru khusus percobaan, atur koneksi di `.env`, lalu jalankan `php artisan migrate`. Jangan arahkan ke database proyek lain.

## Uji

```powershell
php artisan test
```

Pengujian memakai database SQLite di memori dan tidak mengubah database aplikasi. Mencakup login, setup sekali, penolakan akses tamu, penyimpanan insiden/pengaturan, validasi, dan range video.

## Rollback

1. Hentikan server Laravel dengan **Ctrl+C** pada terminal yang menjalankan `artisan serve`.
2. Buka kembali folder **`C:\laragon\www\sentra-cctv`** di VS Code.
3. Jalankan web server Laragon, lalu buka **`http://localhost/sentra-cctv/`**.

Tidak perlu menghapus, memindahkan, atau mengganti file versi lama. Proyek Laravel tetap tersedia jika ingin melanjutkan percobaan. Simpan salinan `database/database.sqlite` saat server berhenti jika ada data percobaan yang ingin dipertahankan. Jangan memakai `migrate:fresh` untuk rollback karena perintah itu menghapus tabel.

## Batas percobaan

Video menggunakan stock footage dan klip dataset CCTV MEVA untuk uji playback; NVR kantor belum diuji. Backup MP4 menyalin file nyata, memverifikasi SHA-256, menyediakan playback salinan, dan menguji pemulihan. Folder uji lokal belum melindungi dari kerusakan disk; gunakan media terpisah untuk operasional. Status salinan dan penjadwal tersedia di menu Backup.

## Pengguna dan keamanan (31 Oktober 2026)

- Buka **Pengguna & akses** sebagai Administrator IT untuk mengelola akun petugas yang diizinkan menggunakan PC ruang security, memilih kamera, memberi izin rekaman, mengganti password, atau menonaktifkan akun. Pilihan peran HRD/Manager dari versi sebelumnya masih ada dan tidak otomatis memberikan izin mengakses dari luar ruang security. Tinjau akun yang sudah ada bersama IT.
- Pengaturan, backup, dan manajemen pengguna hanya untuk admin. Kamera, insiden, video lokal, dan arsip diperiksa izinnya di server, termasuk saat URL dibuka langsung. Tanpa penugasan kamera, akun baru tidak mendapatkan tayangan.
- Perubahan akun mencabut sesi Laravel pengguna; perubahan akun sendiri meminta login ulang. Sesi kedaluwarsa setelah 120 menit tanpa permintaan ke server (`SESSION_LIFETIME=120`); pemeriksaan kamera pada tab pantauan yang terlihat memperbarui aktivitas sesi. Cookie sesi berakhir saat browser ditutup (fitur pemulihan sesi browser dapat mempertahankan cookie). Tidak ada pendaftaran publik atau password bawaan.
- Log keamanan mencatat login, perubahan akses, penolakan admin, mutasi data, dan akses video lokal. Log bukan rekaman seluruh aktivitas player gateway. Reset password dilakukan admin; pemulihan lewat email dan MFA belum tersedia.
- Login menggunakan hash password, CSRF, pembatasan percobaan login, sesi terenkripsi di database, cookie HttpOnly/SameSite, dan respons privat tanpa cache. Ini bukan hasil audit keamanan produksi.
- HTTP localhost untuk uji pada satu PC. Jika memakai beberapa PC ruang security, siapkan HTTPS tepercaya untuk aplikasi dan gateway, set `APP_URL` ke alamat HTTPS dan `SESSION_SECURE_COOKIE=true`, lalu bangun ulang cache konfigurasi. Batasi akses jaringan ke PC ruang security yang disetujui IT; document root tetap `public`. Akses remote dari luar kantor dibatalkan.
- Login dan izin Laravel **tidak otomatis melindungi stream gateway**. Autentikasi, pencabutan akun, playlist, dan segmen gateway harus dilindungi terpisah atau diintegrasikan dengan otorisasi server. Panduan satu kamera tersedia di [Panduan-Gateway-Hikvision.md](Panduan-Gateway-Hikvision.md). Gateway belum dipasang; kapasitas 8–9 NVR belum diuji.

Data localStorage versi HTML tidak otomatis masuk database Laravel. Data dan halaman versi lama tetap utuh untuk perbandingan.

## Pilot playback CCTV MEVA

Satu kamera tambahan: **Terminal · MEVA G331**, rekaman sumber **7 Maret 2018, 16:50:00–16:55:00**, sekitar 5 menit / 68 MiB / 1080p. Zona waktu sumber tidak diasumsikan WIB. Tidak mengganti tiga rekaman lama maupun mengubah akun dan catatan yang sudah ada.

Uji: buka Riwayat rekaman, pilih Terminal · MEVA G331 dan tanggal 2018-03-07 (atau kosongkan filter tanggal). Putar, geser ke menit 03:00, tandai insiden, lalu buka ulang posisi tersebut dari Catatan insiden. Tanggal penanda dari klip mengikuti tanggal arsip sumber; catatan dibuat saat pengujian, bukan kejadian perusahaan sebenarnya.

Untuk kembali tanpa klip tambahan, jalankan di folder aplikasi:

    php artisan sentra:meva off

Aktifkan kembali dengan:

    php artisan sentra:meva on

Muat ulang browser setelah mengganti mode. Toggle menyembunyikan kamera/arsip dan menutup route medianya. Catatan insiden tetap ada; replay klip pilot tersedia lagi setelah diaktifkan. Jangan gunakan migrate:fresh atau mengganti database untuk rollback.

Sumber: [MEVA](https://mevadata.org/), Kitware Inc. / IARPA, [CC BY 4.0](https://mevadata.org/resources/MEVA-data-license.txt). Klip berisi skenario dataset yang diperagakan, bukan insiden perusahaan. [AVI asli](https://mevadata-public-01.s3.amazonaws.com/drops-123-r13/2018-03-07/16/2018-03-07.16-50-00.16-55-00.bus.G331.r13.avi). Perubahan teknis: video AVI ke MP4 H.264 30 fps dengan FFmpeg; timestamp dinormalisasi untuk playback browser. Kredit, lisensi, dan tautan asli tersedia di pemutar dan ekspor metadata.

Pilot hanya memvalidasi arsip, seek, dan penanda. Kriteria perusahaan yang masih harus diuji dengan sumber CCTV sebenarnya adalah akses real-time dan backup rekaman sesuai retensi. Uji motion detection telah dikeluarkan dari pemutar. File asli tidak dihapus oleh Sentra. Retensi hanya menghapus salinan backup milik Sentra yang tidak memiliki referensi catatan kejadian.


## Pengaturan kamera dan backup

1. Buka **Pengaturan**. Jika akses perangkat belum tersedia, lewati langkah kamera.
2. Untuk tayangan perusahaan, gunakan halaman player WebRTC/HLS dari gateway. IP kamera atau URL RTSP saja belum dapat diputar oleh browser; gateway dan perekaman NVR tetap harus disiapkan oleh teknisi. Form ini tidak memasang atau menghubungkan Frigate secara otomatis.
3. Pilih **Video uji bawaan**, atau folder berisi segmen MP4 yang sudah selesai ditulis untuk satu kamera. File yang berubah dalam 60 detik terakhir ditunda. Waktu arsip folder mengikuti waktu perubahan file, bukan waktu kejadian kamera.
4. Pilih tujuan lokal untuk uji, atau folder disk/NAS yang sudah terpasang. Periksa izin akses pada komputer server, bukan komputer pengguna browser. Media fisik terpisah perlu dipastikan oleh operator.
5. Simpan konfigurasi, lalu buka **Backup → Backup sekarang**. Salinan dapat diputar dan diuji pemulihannya. Maksimal 10 salinan baru diproses per putaran; putaran berikutnya melanjutkan file tertunda. Gunakan folder maksimal 500 MP4 per kamera/periode.
6. Untuk otomatisasi, aktifkan opsi otomatis dan pilih interval 5/15/60 menit atau harian. Laravel `schedule:run` harus dipanggil setiap menit. Penjadwal Windows instalasi Laragon ini bernama `SentraCCTV-Backup`, berjalan tanpa jendela saat pengguna login. Status aktif ditentukan dari heartbeat terbaru, bukan sekadar konfigurasi tersimpan.

Retensi berlaku untuk salinan backup, dihitung dari tanggal salinan pertama. Salinan dengan referensi catatan kejadian tidak dihapus otomatis. Pengaturan retensi rekaman asli tetap berada di NVR/gateway. Kegagalan akses tujuan atau pemeriksaan hash tidak boleh dianggap backup berhasil. Uji pemulihan membuat salinan sementara, mencocokkan hash, lalu membersihkan file uji.

Panel **Backup & kesehatan → Kapasitas & retensi** membaca ruang volume tujuan melalui sistem operasi. Isi **Volume backup per hari (GB)** di Pengaturan untuk mendapatkan estimasi hari dan kekurangan kapasitas. Angka ini harus mencakup sumber backup yang dipilih; bukan otomatis seluruh NVR. Batas alokasi Sentra opsional membatasi penggunaan salinan pada volume/NAS bersama. Gunakan kuota yang benar dari administrator NAS; pembacaan ruang volume belum tentu mencerminkan kuota pengguna. GB menggunakan 1 miliar byte.

Sebelum setiap penyalinan, Sentra memeriksa ruang untuk seluruh file sementara dan menyisakan 5% volume, minimal 1 GB. Kapasitas tidak terbaca atau ruang/alokasi tidak cukup menahan penyalinan baru. Pemeriksaan ini bukan reservasi ruang terhadap aplikasi lain; hasil salinan tetap diverifikasi. Estimasi retensi memperhitungkan salinan biasa yang kelak dapat diganti setelah kedaluwarsa dan mengecualikan bukti kejadian. Estimasi bukan jaminan kelengkapan rekaman atau validasi NAS fisik. Salinan kedaluwarsa pada tujuan aktif dibersihkan sesuai kebijakan sebelum penyalinan; file asli, bukti kejadian, dan salinan pada tujuan lama tidak dihapus oleh proses ini. Memperpendek retensi memerlukan konfirmasi admin; sistem tidak memendekkannya otomatis ketika ruang habis.
