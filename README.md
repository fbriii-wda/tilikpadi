# Tilik Padi

Portal administrasi Tilik Padi menggunakan Firebase Authentication untuk akun dan Cloud Firestore untuk profil, katalog, tingkat keparahan, riwayat scan, serta foto berukuran kecil. MySQL tidak digunakan oleh jalur runtime PHP.

## Menjalankan portal

1. Letakkan proyek di `C:\laragon\www\Tilik_Padi` dan jalankan Apache di Laragon. MySQL tidak perlu dijalankan untuk portal.
2. Pastikan Composer dependencies tersedia (`composer install`) dan PHP memiliki ekstensi `openssl`, `sodium`, `fileinfo`, dan `gd`.
3. Simpan service-account Firebase di luar folder web publik dan atur `FIREBASE_CREDENTIALS` ke path-nya. Service account memerlukan akses Firebase Authentication dan Firestore.
4. Atur `FIREBASE_WEB_API_KEY` memakai Web API key dari konfigurasi Firebase Flutter. `.htaccess` menyediakan nilai untuk Laragon; setel environment variable yang sama pada hosting produksi.
5. Buka `http://localhost/Tilik_Padi/`. Login portal hanya menerima akun Firebase dengan email terverifikasi dan custom claim `admin: true`.

Untuk memberi hak administrator kepada akun yang sudah memverifikasi email, jalankan dari root proyek:

```powershell
php scripts/grant_firebase_admin.php <FIREBASE_UID>
```

Jangan menetapkan claim admin berdasarkan email yang belum diverifikasi. Pengelolaan akun di portal membaca Firebase Authentication dan Firestore; menonaktifkan akun mempertahankan dokumen dan riwayatnya.

Firebase mengirim tautan verifikasi email, bukan kode angka. Jika belum menerima email, coba masuk dengan akun tersebut; untuk akun yang belum terverifikasi, portal akan meminta Firebase mengirim ulang tautan. Periksa juga folder spam/Promosi.

## Skema Firebase aktif

- Profil pengguna: `user/{uid}`.
- Riwayat scan: `user/{uid}/scan_history/{scanId}`.
- Foto scan: `user/{uid}/scan_images/{scanId}`.
- Katalog penyakit: `disease_catalog/{id}`; dokumen foto terpisah di `disease_catalog_images/{id}`.
- Tingkat keparahan: `severity_levels/{id}`.
- Materi edukasi penyakit: `disease_education/{diseaseId}`. Materi cocok dengan katalog memakai ID katalog; penyakit di luar katalog memakai ID stabil berbasis nama.

Login/registrasi portal, API scan, dashboard, riwayat, katalog, dan manajemen akun menggunakan Firebase. Foto diproses menjadi JPEG bila perlu, lalu disimpan sebagai field bytes Firestore dengan batas 700 KiB per foto. Berkas unggahan awal dibatasi 5 MB untuk katalog dan 10 MB untuk scan. Dokumen gambar disimpan terpisah agar daftar katalog/scan tidak mengunduh semua bytes sekaligus.

Detail edukasi dikelola melalui portal admin dan disimpan di Firestore. Endpoint penarikan referensi menerima tautan HTTPS publik, membatasi ukuran respons, dan tidak mengikuti redirect otomatis.

### Tanpa billing dan batas penyimpanan foto

Firebase Cloud Storage tidak tersedia pada Spark tanpa billing. Implementasi ini tidak memanggil Firebase Storage; foto kecil disimpan di Firestore. Ini menghindari billing Storage tetapi memakai kuota Firestore dan bukan pilihan ideal untuk dataset training beresolusi tinggi. Dataset training yang membutuhkan foto asli besar perlu penyimpanan objek; saat ini belum ada dataset training di repository/proyek untuk dimigrasikan, hanya model `best.tflite` yang dibundel di aplikasi.

Ikuti batas pemakaian dan kuota Firestore pada [halaman harga Firebase](https://firebase.google.com/pricing). Jika foto tidak dapat dikompres di bawah 700 KiB, aplikasi menolak unggahan secara eksplisit, bukan menyimpan foto di MySQL atau server lokal.

## Migrasi data lama

Katalog 5 penyakit, 3 gambar lokal yang tersedia, dan 3 tingkat keparahan telah disalin ke Firestore. Skrip migrasi mempertahankan baris MySQL serta file lokal sebagai arsip/rollback:

```powershell
php scripts/migrate_mysql_catalog_to_firebase.php
php scripts/migrate_mysql_catalog_to_firebase.php --apply
php scripts/migrate_mysql_detections_to_firestore.php
php scripts/migrate_mysql_detections_to_firestore.php --apply
```

Migrasi telah menggabungkan metadata dari 43 baris deteksi MySQL ke dokumen scan Firestore yang sudah cocok berdasarkan UID dan `source_ref`; tidak dibuat duplikat scan. Katalog memakai ID migrasi stabil dan akan menolak dokumen target yang tidak ditandai sebagai data migrasi tersebut. Data MySQL serta file lama tetap tidak dihapus.

MySQL hanya diperlukan sementara oleh dua skrip migrasi untuk membaca sumber lama. Setelah arsip/backup dibuat dan tidak ada lagi kebutuhan rollback, `config/database.php` serta database lama dapat dipindahkan dari hosting; jangan hapus sebelum verifikasi jumlah data dan akses gambar selesai. Akun Firebase tetap menggunakan UID Firebase; akun MySQL lama atau konflik email tidak otomatis diberi hak administrator.

## Flutter dan endpoint publik

Flutter mengautentikasi pengguna melalui Firebase Auth dan menyimpan metadata serta foto scan langsung di Firestore. Foto diproses di perangkat menjadi JPEG maksimal 700 KiB, lalu ditulis ke `user/{uid}/scan_images/{scanId}` dan ditautkan ke riwayat scan. Unggah foto tidak lagi memerlukan `api/detections.php`, `api/detection-image.php`, atau alamat IP server lokal.

Foto lama yang sudah tidak tersedia pada perangkat tidak dapat dipulihkan: baris deteksi MySQL lama tidak memiliki path foto. Jika file scan lama masih ada di perangkat, sinkronisasi aplikasi dapat mengunggahnya; jika tidak, hanya metadata scan yang tersimpan.

URL API publik masih diperlukan untuk katalog penyakit. Untuk APK publik, atur `TILIKPADI_API_BASE_URL` ke URL API hosting yang memakai HTTPS, misalnya:

```powershell
flutter build apk --release --dart-define=TILIKPADI_API_BASE_URL=https://domain-anda.example/Tilik_Padi/api
```

Foto lama akan diunggah ulang otomatis dari aplikasi saat file lokalnya masih tersedia. Foto yang sudah hilang dari perangkat tidak dapat dipulihkan.

Firestore Security Rules sumbernya berada pada `C:\flutter\flutter_tilikpadi\firestore.rules`; publikasikan rules terbaru melalui Firebase Console sebelum menggunakan APK yang diperbarui. Rules membatasi unggah foto ke akun pemilik scan dan ukuran 700 KiB.

## Catatan operasional

- `firebase_connect.php` menguji akses baca Firestore. Folder `config` memblokir akses HTTP ke file kredensial.
- Foto katalog yang sudah dimigrasikan disajikan melalui `api/firestore-image.php`; foto scan hanya dapat dibaca oleh sesi administrator portal.
- Admin API memverifikasi Firebase ID token dan mewajibkan email terverifikasi untuk sinkronisasi scan.
- Jangan menaruh service-account JSON atau password di repository. Firebase Web API key adalah konfigurasi klien, bukan service-account credential.
