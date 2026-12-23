# Phase 0: Temuan proyek

Diperiksa pada 23 Desember 2026, commit `e04ebcb`.

## Kesimpulan

Repositori ini adalah skeleton Laravel 13 yang belum dimodifikasi. Tidak ada
modul, skema bisnis, atau login yang harus dipertahankan. Stack Laravel tetap
dipakai karena cocok dengan kebutuhan CONNEXIS dan dengan hosting Rumahweb.

## Kondisi repositori

| Aspek | Temuan |
|---|---|
| Bahasa dan framework | PHP `^8.3`, Laravel 13.49 |
| Frontend | Blade, Tailwind CSS 4, Vite 8. Belum ada framework JavaScript |
| Database | SQLite (bawaan). Driver `mariadb` sudah tersedia di konfigurasi |
| Struktur | Struktur ringkas Laravel 11+ (`bootstrap/app.php`), belum ada modul |
| Autentikasi | Hanya model `User` dan tabel bawaan. Belum ada halaman login |
| Skema database | Tabel bawaan: `users`, `sessions`, `cache`, `jobs`, dan pendukungnya |
| Pengujian | PHPUnit 12, 2 tes contoh |
| Halaman | Hanya halaman `welcome` bawaan |

Hasil pemeriksaan dasar: `composer install`, migrasi, 2 dari 2 tes, dan
`npm run build` semuanya berhasil.

## Hal yang perlu ditindaklanjuti di Phase 2

1. **Database pengembangan berbeda dari produksi.** SQLite tidak mendukung
   penguncian baris seperti MariaDB, padahal stok dan upah bergantung padanya.
   Tes yang menyentuh stok dan upah harus dijalankan juga di MariaDB.
2. **Disk privat bisa dibuka lewat URL bertanda tangan.** Pada
   `config/filesystems.php`, disk `local` memakai `'serve' => true`. Untuk KTP,
   opsi ini dimatikan supaya setiap akses melewati pemeriksaan izin dan tercatat.
3. **Bahasa aplikasi masih `en`.** Perlu diubah ke `id`, zona waktu
   `Asia/Jakarta` (atau sesuai lokasi proyek).

## Hosting: shared hosting Rumahweb

Batasan per paket, dibaca dari [halaman paket Rumahweb](https://www.rumahweb.com/hosting-murah/)
pada 23 Desember 2026:

| | Entry | Small | Medium | Large |
|---|---|---|---|---|
| Interval cron minimum | 1 jam | 30 menit | 15 menit | 5 menit |
| Akses SSH | Tidak | Tidak | Ya | Ya |
| RAM | 512 MB | 1 GB | 2 GB | 3 GB |
| Entry process (permintaan PHP bersamaan) | 10 | 15 | 20 | 30 |
| Penyimpanan | 1 GB | Unlimited | Unlimited | Unlimited |
| Batas inode (jumlah file) | Unlimited | 250.000 | 250.000 | 250.000 |

Fakta lain yang memengaruhi rancangan:

- **PHP tersedia sampai 8.4** ([panduan Rumahweb](https://www.rumahweb.com/journal/cara-mengganti-versi-php-di-cpanel/)),
  sehingga syarat Laravel 13 (PHP 8.3) terpenuhi.
- **Database MariaDB**, versinya tidak disebutkan. Perlu dicek di cPanel. Rancangan
  ini membutuhkan minimal MariaDB 10.3.
- **Backup mingguan Rumahweb bersyarat**: hanya berjalan bila akun di bawah 5 GB
  dan/atau di bawah 75.000 file, dan Rumahweb menyatakan tidak bertanggung jawab
  atas kehilangan data. CONNEXIS wajib punya backup sendiri.
- **Beberapa fungsi PHP diblokir** ([daftar Rumahweb](https://www.rumahweb.com/journal/php-function-cpanel/),
  19 Desember 2022), antara lain `exec`, `proc_open`, `readfile`, `fpassthru`, `symlink`, dan
  `mail`. Akibatnya `mysqldump` tidak bisa dipanggil, `Storage::download()` gagal, dan email
  harus lewat SMTP. `tests/Unit/HostingCompatibilityTest.php` menjaga kode dari fungsi ini.
- Aplikasi sendiri memakai sekitar 9.300 file (paket 17 MB), jauh di bawah
  batas inode. Yang akan tumbuh adalah lampiran dokumen.

**Rekomendasi: paket Medium atau lebih tinggi.** SSH membuat pembaruan aplikasi
aman dan cepat, dan cron 15 menit cukup untuk backup serta pengingat. Paket Small
masih bisa dipakai, tetapi pembaruan harus lewat File Manager. Paket Entry tidak
disarankan: ruang 1 GB cepat habis oleh foto bon dan surat jalan.
