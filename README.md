# Tilik Padi

Portal web administrator Tilik Padi berbasis PHP, MySQL, dan Firebase untuk memantau pengguna serta riwayat deteksi penyakit padi.

## Menjalankan di Laragon

1. Letakkan folder proyek di `C:\laragon\www\Tilik_Padi`.
2. Jalankan Laragon, lalu aktifkan Apache dan MySQL.
3. Pastikan database `tilikpadi` dan tabel `user` sudah tersedia di Laragon.
4. Pengaturan koneksi ada di [`config/database.php`](./config/database.php). Secara default, aplikasi memakai `127.0.0.1:3306`, username `root`, tanpa kata sandi, dan database `tilikpadi`.
5. Buka `http://localhost/Tilik_Padi/`.
6. Pilih **Register Now** untuk membuat akun pertama. Setelah berhasil, akun tersebut langsung masuk ke dashboard.

Untuk pengaturan koneksi lain, atur environment variables `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD`, dan `DB_NAME`.

PHP harus memiliki ekstensi `mysqli` aktif. Dashboard dan halaman komponen meminta login; gunakan **Logout** untuk mengakhiri sesi.

### Statistik dashboard

Jalankan migrasi [`database/migrations/20261022_add_last_login_at.sql`](./database/migrations/20261022_add_last_login_at.sql) satu kali pada database `tilikpadi` sebelum login atau registrasi berikutnya (misalnya lewat tab **SQL** di phpMyAdmin). Untuk masa transisi, jumlah pendaftar aplikasi dan login hari ini pada dashboard memakai Firebase Authentication, sama seperti daftar **Pengguna Aplikasi** di Manajemen Pengguna. Grafik, riwayat, dan jenis penyakit tetap dihitung dari MySQL.

Kartu jenis penyakit menghitung nama penyakit unik dari tabel MySQL `detection` dan diperbarui otomatis setiap 60 detik.

Grafik aktivitas pemindaian, riwayat terbaru, dan distribusi tingkat keparahan memakai tabel `detection` dan `tingkat_keparahan` di MySQL. Grafik dapat difilter berdasarkan tahun melalui pemilih tanggal. Nilai ditampilkan dari data yang benar-benar tercatat; bila belum ada hasil scan, ringkasan akan kosong/bernilai 0 dan tidak menggunakan data contoh.

Halaman `riwayat_pemantauan.php` menampilkan 100 hasil scan terbaru dari MySQL, termasuk waktu, pengguna, klasifikasi penyakit, skor confidence, dan label keparahan. Path citra pada `detection.image_path` dipakai untuk membuat URL bertanda tangan Firebase Storage. Jalankan migrasi [`database/migrations/20261022_add_infected_ratio_to_detection.sql`](./database/migrations/20261022_add_infected_ratio_to_detection.sql) agar tersedia kolom opsional `infected_ratio_percent`; nilainya tetap “belum tercatat” sampai proses aplikasi pemindai mengisinya. Set `FIREBASE_STORAGE_BUCKET` agar gambar dari Storage dapat ditampilkan.

Dashboard web ini adalah portal administrasi dan analitik; pemindaian kamera dan inferensi model berjalan di aplikasi Flutter. Hasil scan baru dikirim ke MySQL melalui API setelah UID Firebase pengguna ditautkan ke akun MySQL. Panduan penyakit pada aplikasi Flutter tetap tersedia lokal dan dapat disalin sebagai data awal katalog admin.

### Katalog edukasi penyakit

Kategori keparahan tidak digunakan pada katalog penyakit dan sudah dihapus dari formulir serta tabelnya. Untuk database lama, jalankan [`database/migrations/20261202_remove_severity_from_disease_catalog.sql`](./database/migrations/20261202_remove_severity_from_disease_catalog.sql). Kategori keparahan pada data pemindaian tetap digunakan secara terpisah.

Halaman `management_penyakit.php` menyediakan CRUD katalog penyakit. Nama penyakit, penyebab, pencegahan, rekomendasi, dan path gambar disimpan pada tabel MySQL `disease_catalog`. Jalankan migrasi [`database/migrations/20261022_create_disease_catalog.sql`](./database/migrations/20261022_create_disease_catalog.sql) pada database `tilikpadi` melalui phpMyAdmin. Jika tabel katalog sudah dibuat sebelumnya, jalankan juga [`database/migrations/20261121_make_disease_catalog_ratio_optional.sql`](./database/migrations/20261121_make_disease_catalog_ratio_optional.sql); migrasi ini mempertahankan data rasio lama tetapi mengizinkan katalog disimpan tanpa rasio.

Untuk mengisi katalog awal dari panduan Flutter, jalankan [`database/migrations/20261213_seed_flutter_disease_catalog.sql`](./database/migrations/20261213_seed_flutter_disease_catalog.sql) satu kali. Seed menambahkan lima panduan penyakit dan melewati nama yang sudah ada. Dua gambar Flutter perlu disalin ke `uploads/disease_catalog/` dengan nama `b29ab449e3c357800928165a7448c165.jpg` dan `f78d867e09ce7d60811f6ad76029cc92.jpg`; gambar lain memang belum tersedia pada aset Flutter. Jika menyiapkan komputer lain, salin folder `uploads/disease_catalog/` juga.

Gambar JPG, PNG, atau WEBP (maksimal 5 MB) disimpan secara lokal di `uploads/disease_catalog/`, sedangkan lokasi gambar disimpan di MySQL. Folder ini berada di server Laragon dan tidak disertakan dalam Git; salin folder tersebut secara terpisah jika memindahkan aplikasi atau basis datanya. Perubahan penyimpanan lokal ini hanya berlaku untuk gambar katalog penyakit. Gambar pemindaian pada riwayat tetap memakai Firebase Storage dan memerlukan `FIREBASE_STORAGE_BUCKET`.

Catatan: kolom Pencegahan katalog kini disimpan dan ditampilkan pada tabel. Untuk database lama, jalankan [`database/migrations/20261202_add_prevention_to_disease_catalog.sql`](./database/migrations/20261202_add_prevention_to_disease_catalog.sql); data katalog yang sudah ada akan menampilkan “Belum diisi” sampai diperbarui.

### Manajemen akun pengguna

Halaman `management_pengguna.php` mengelola akun portal pada MySQL dan menampilkan akun aplikasi dari Firebase Authentication pada daftar terpisah. Daftar Firebase menampilkan UID, email, nama, status akun, waktu pendaftaran/login, serta kecocokan email dengan akun portal; akun Firebase tidak otomatis dibuat atau diubah di MySQL. Firebase Auth hanya dibaca (maksimal 1.000 akun per tampilan), dan kata sandi maupun hash tidak pernah ditampilkan. Pastikan ekstensi PHP OpenSSL aktif dan akun layanan Firebase memiliki izin membaca pengguna Authentication. Peran portal yang tersedia adalah Administrator dan Petani. Untuk membersihkan peran Penyuluh Pertanian yang mungkin tertinggal pada database lama, jalankan migrasi [`database/migrations/20261022_remove_counselor_role.sql`](./database/migrations/20261022_remove_counselor_role.sql); migrasi hanya menghapus peran jika tidak sedang dipakai akun mana pun. Akun portal baru harus memiliki kata sandi minimal 8 karakter; kata sandi selalu di-hash oleh PHP dan tidak pernah ditampilkan atau disinkronkan.

Setelah perubahan akun berhasil di MySQL, profil non-rahasia (ID MySQL, nama, email, dan peran) disinkronkan ke dokumen Firestore `users/{id_user}`. Hapus akun akan menghapus dokumen pasangan. Kegagalan Firebase ditampilkan sebagai peringatan dan dicatat pada log PHP; MySQL tetap menjadi sumber data utama. Akun layanan memerlukan izin baca/tulis Firestore.

Halaman ini khusus Administrator. Jika akun pertama dibuat melalui registrasi umum dan belum memiliki peran, tetapkan peran Administrator pada akun tepercaya melalui phpMyAdmin sebelum membuka manajemen pengguna:
`UPDATE \`user\` SET id_role = (SELECT id_role FROM role WHERE nama_role = 'Administrator' LIMIT 1) WHERE id_user = ID_AKUN;`

## Koneksi Firebase Firestore

`firebase_connect.php` menggunakan akun layanan Firebase. Secara default, file kredensial harus berada di `config/firebase_key.json`; lokasi lain dapat ditentukan melalui environment variable `FIREBASE_CREDENTIALS`. Sebaiknya simpan file tersebut di luar folder web publik. Akses HTTP ke folder `config` juga diblokir oleh `config/.htaccess`.

Pastikan ekstensi PHP `openssl` dan `sodium` aktif, database Firestore sudah dibuat, akun layanan memiliki izin baca Firestore, dan dependensi Composer sudah terpasang (`composer install`). Buka `http://localhost/Tilik_Padi/firebase_connect.php` untuk menguji koneksi baca ke Firestore melalui REST API. Pesan sukses hanya ditampilkan setelah permintaan Firestore berhasil.

### API aplikasi dan sinkronisasi deteksi

Flutter memakai Firebase Authentication dan Firestore untuk login serta riwayat lokal pengguna; dashboard dan riwayat admin memakai MySQL. Endpoint `api/detections.php` memverifikasi Firebase ID token, lalu menghubungkan akun dengan aman: email Firebase harus terverifikasi; akun MySQL Petani dengan email yang sama akan ditautkan otomatis, atau akun Petani baru dibuat jika belum ada. Akun non-Petani seperti Administrator tidak pernah ditautkan otomatis. API token MySQL lama juga tetap didukung.

Token Firebase pada sinkronisasi diverifikasi secara lokal berdasarkan tanda tangan dan masa berlakunya agar setiap riwayat tidak memicu permintaan jaringan tambahan ke Firebase. Kunci publik Google disimpan sementara di cache filesystem; pastikan proses PHP dapat menulis ke direktori temporary sistem. Jika token dicabut atau akun dinonaktifkan, token yang sudah terbit masih dapat dipakai sampai kedaluwarsa (maksimal sekitar satu jam).

Jalankan [`database/migrations/20261213_sync_flutter_history_to_detection.sql`](./database/migrations/20261213_sync_flutter_history_to_detection.sql) satu kali agar tabel deteksi dapat menyimpan confidence yang tidak tersedia pada sebagian riwayat lama dan ID sumber untuk mencegah duplikasi impor. Saat Flutter membuka riwayat Firestore, scan baru maupun lama dikirim ke MySQL; scan lama yang belum menyimpan confidence tetap ditampilkan sebagai “Belum tercatat”, bukan diberi angka palsu. Sinkronisasi diulang saat aplikasi dibuka/dilanjutkan dan aman terhadap duplikasi. Hasil baru menyimpan penyakit dengan confidence tertinggi dari setiap scan. Kegagalan sinkronisasi ditampilkan di aplikasi; hasil sumber tetap ada di Firestore untuk dicoba kembali.

Perubahan aturan Firestore agar riwayat Flutter dapat menyimpan confidence sudah dipublikasikan ke Firebase project `tilikpadi`. File sumbernya adalah `firestore.rules` di folder proyek Flutter. Untuk memublikasikan perubahan aturan berikutnya, dari folder Flutter jalankan:

```powershell
firebase deploy --only firestore:rules --project tilikpadi
```

Katalog edukasi Flutter membaca `api/disease-catalog.php`, yang memakai MySQL sebagai sumber utama, dan memakai panduan lokal bila API belum dapat dijangkau. Perubahan katalog di web muncul saat Flutter dibuka/dilanjutkan kembali.

Alamat default `http://10.0.2.2/Tilik_Padi/api` hanya untuk Android Emulator saat debug. Untuk ponsel fisik di jaringan Wi-Fi yang sama, build ulang dengan alamat IP laptop, contohnya:

```powershell
flutter build apk --debug --dart-define=TILIKPADI_API_BASE_URL=http://192.168.1.10/Tilik_Padi/api
```

Pastikan Apache/MySQL aktif dan Windows Firewall mengizinkan koneksi perangkat ke Apache. Android debug mengizinkan HTTP lokal; build rilis harus memakai API HTTPS.

Foto scan lama saat ini berada di penyimpanan lokal perangkat, tidak di Firestore, sehingga tidak dapat dipindahkan ke admin. Sinkronisasi scan baru mengirim metadata hasil deteksi; untuk menampilkan foto, diperlukan upload tambahan ke Firebase Storage dan konfigurasi `FIREBASE_STORAGE_BUCKET` di web.

`api/auth.php` juga menyediakan registrasi/login email-kata sandi MySQL dan token API 30 hari untuk klien non-Firebase. Jalankan [`database/migrations/20261210_create_api_tokens.sql`](./database/migrations/20261210_create_api_tokens.sql) bila fitur token tersebut digunakan; token mentah tidak disimpan di server.

Contoh body `POST` (confidence berupa angka 0–1; riwayat lama boleh memakai `null` bila mengirim `source_ref` stabil; `image_path` opsional):

```json
{
  "nama_penyakit": "Blas Padi",
  "confidence": 0.92,
  "severity": "Parah",
  "infected_ratio_percent": 68.5,
  "image_path": "disease-catalog/contoh.jpg"
}
```

`severity` opsional dan harus sama dengan label pada tabel `tingkat_keparahan`. `infected_ratio_percent` opsional serta harus berada pada rentang 0–100. Riwayat dapat dibaca dengan `GET /Tilik_Padi/api/detections.php?limit=20&offset=0`; batas `limit` adalah 100.