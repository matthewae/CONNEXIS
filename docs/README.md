# Dokumentasi CONNEXIS

| Dokumen | Isi |
|---|---|
| [01-temuan-proyek.md](01-temuan-proyek.md) | Phase 0: kondisi repositori dan batasan hosting |
| [02-arsitektur.md](02-arsitektur.md) | Phase 1: arsitektur, modul, struktur folder, strategi hosting, rencana pengembangan |
| [03-basis-data.md](03-basis-data.md) | Phase 1: ERD dan aturan integritas data |
| [04-alur-dan-hak-akses.md](04-alur-dan-hak-akses.md) | Phase 1: alur bisnis dan matriks peran |
| [05-keputusan-terbuka.md](05-keputusan-terbuka.md) | Pertanyaan bisnis, asumsi sementara, dan catatan regulasi |
| [06-pemasangan-rumahweb.md](06-pemasangan-rumahweb.md) | Panduan memasang, memperbarui, dan mencadangkan di Rumahweb |
| [ui/pratinjau-ui.html](ui/pratinjau-ui.html) | Pratinjau arah tampilan (data contoh, bukan aplikasi) |

## Menjalankan di komputer

Nyalakan MySQL dari Laragon atau XAMPP (MySQL 8.0 atau MariaDB 10.3 ke atas). Isi database
bisa dilihat di phpMyAdmin.

Pertama kali. Perintah ini membuat `.env`, database `connexis`, dan semua tabelnya:

```bash
composer setup
php artisan connexis:create-admin
```

Bila kata sandi `root` tidak kosong, salin `.env.example` menjadi `.env` dan isi
`DB_PASSWORD` sebelum menjalankan `composer setup`.

`APP_KEY` di `.env` dibuat sekali dan tidak diganti bila perintah itu diulang. Jangan menggantinya
sendiri, karena NIK dan KTP pekerja dienkripsi dengan kunci itu.

Setiap selesai `git pull`:

```bash
composer app:update
```

Data contoh untuk mencoba (hanya bisa di lingkungan `local`). Akunnya `admin@connexis.test`,
`hrd@connexis.test`, `pengawas@connexis.test`, `alat@connexis.test`, `logistik@connexis.test`,
dan lainnya, dengan kata sandi `connexis-demo-1`.
Perintah ini aman diulang, dan hanya menambah contoh yang belum ada:

```bash
php artisan db:seed
```

Pemeriksaan lengkap sebelum mengirim perubahan (format, analisis statis, batas
modul, dan tes):

```bash
composer check
```

## Catatan kemajuan

| Phase | Status | Keterangan |
|---|---|---|
| 0. Project Discovery | Selesai | Repositori masih skeleton Laravel 13 |
| 1. Architectural Design | Disetujui | Khusus internal, PDF dua versi, jam kerja, kasbon 30%, margin, tanpa verifikasi dua langkah |
| 2a. Login, peran, proyek, registry modul, tampilan | Selesai | Admin dapat membuat proyek dan mengatur siapa yang boleh mengaksesnya. Diuji di SQLite dan MariaDB 10.11 |
| 2b. Dokumen, audit, pengaturan, persetujuan, penomoran, katalog | Selesai | Dokumen contoh dapat diajukan, ditolak, diperbaiki, dan disetujui. Diuji di SQLite, MariaDB 10.11, dan Chromium. Email dan batas unggah di hosting diuji di tahap 2c |
| 2c. Uji pasang di Rumahweb | Siap dipasang | Paket rilis, pemasangan, pembaruan, cron, email, PDF, unggah, dan pemulihan cadangan berjalan di tiruan hosting: Apache, MariaDB 10.11, dan PHP 8.3 dengan fungsi yang diblokir Rumahweb. Seluruh tes juga lulus di MySQL 8.0, bawaan komputer pengembangan. Belum dipasang di Rumahweb. Selesai setelah [langkah periksa](06-pemasangan-rumahweb.md#4-periksa) berhasil di sana |
| 3a. Material: permintaan, PO, penerimaan, gudang, Buku Material, harga klien, laporan dua versi | Selesai | Satu permintaan dapat diikuti sampai Buku Material dan kedua versi PDF. Seluruh tes lulus di SQLite, MySQL 8.0, dan MariaDB 10.11. Belasan proses yang mencatat bersamaan tidak membuat saldo salah, nomor ganda, atau galat. Belum dicoba di Rumahweb |
| 3b. Workforce | Selesai | Bagian 1: pekerja, tarif harian, NIK dan KTP terenkripsi, absensi harian, koreksi dengan persetujuan. Bagian 2: lembur lewat undian yang bisa diperiksa ulang atau pilih langsung, kesediaan, persetujuan, dan jam aktual. Bagian 3: kasbon dari pengajuan sampai lunas, upah mingguan per proyek dengan slip yang rinci, potongan terbatas, dua tahap persetujuan, pembayaran, dan biaya proyek. Bagian 4: rekap kehadiran dan lembur dalam dua versi, rekap upah dan kasbon khusus internal, Excel, slip upah, tanda terima upah dan kasbon, dan surat lembur. Seluruh tes lulus di SQLite, MySQL 8.0, dan MariaDB 10.11, dan alurnya dicoba di Chromium ukuran komputer dan ponsel. Belasan proses yang mengajukan, menyetujui, dan membayar bersamaan tidak membuat bayar ganda atau potong ganda. Belum dicoba di Rumahweb |
| 3c. Equipment | Selesai | Satu catatan per unit dari masuk sampai kembali atau dihapus, serah terima dengan berita acara, sewa dengan persetujuan dan perhitungan hari, pemakaian harian, tarif internal, dan rekap alat dalam dua versi. Seluruh tes lulus di SQLite, MySQL 8.0, dan MariaDB 10.11, dan alurnya dicoba di Chromium ukuran komputer dan ponsel. Belasan proses yang mengirim, menyewa, dan membiayai alat yang sama bersamaan tidak membuat biaya ganda atau unit di dua tempat. Belum dicoba di Rumahweb |
| Tambahan: folder proyek | Selesai | Proyek yang berkaitan, misalnya SD dan SMP dari satu sekolah, disatukan dalam satu folder di daftar dan pemilih proyek |
| 3d. Rekap biaya dan Logistics | Selesai | Rekap biaya proyek: material, tenaga kerja, alat, dan angkutan dalam satu laporan dua versi, dan rekap satu folder khusus internal di layar, PDF, dan Excel. Angkutan: permintaan tanpa tarif, order dengan dua tahap persetujuan, biaya menurut volume aktual, pembayaran bertahap, order cetak, dan rekap dua versi. Seluruh tes lulus di SQLite, MySQL 8.0, dan MariaDB 10.11, dan alurnya dicoba di Chromium ukuran komputer dan ponsel. Belasan proses yang membayar dan mencatat volume bersamaan tidak membuat bayar ganda atau biaya ganda. Belum dicoba di Rumahweb |
| 4. Integration | Selesai | Satu bulan proyek dijalankan lewat semua modul oleh peran yang berbeda, dan setiap angkanya sama dengan hitungan tangan. Semua halaman dibuka oleh 10 peran. Kesalahan yang ditemukan dan diperbaiki: persetujuan milik modul yang dimatikan, rekap klien yang kurang bila modulnya dimatikan, upah yang terhitung dua kali setelah dibatalkan dan dihitung ulang, PO di proyek yang sudah selesai, dan Manajer Proyek yang tidak bisa membetulkan pemakaian alat sebelum lewat seminggu. Seluruh tes lulus di SQLite, MySQL 8.0, dan MariaDB 10.11. Belum dicoba di Rumahweb |
| 5. Quality Assurance | Selesai | Fungsi, keutuhan data, hak akses, tampilan, kecepatan, dan penanganan kesalahan diperiksa terhadap spesifikasi. Dengan data tiruan tiga tahun (100 proyek, 186 ribu baris absensi, 286 ribu riwayat) halaman terbuka di bawah 0,6 detik di komputer uji. Kesalahan yang ditemukan dan diperbaiki: tombol simpan yang tetap mati setelah gangguan, unggahan yang macet saat sinyal putus, dokumen yang tersimpan terpotong saat disk penuh, batas Excel pemakaian material yang salah hitung, dan halaman galat akibat alamat rusak. Seluruh tes lulus di SQLite, MySQL 8.0, dan MariaDB 10.11. Paket rilis diuji ulang di tiruan hosting: pasang baru, pembaruan dari versi 2c, dan pembaruan yang gagal di tengah, yang mengembalikan versi dan data lama. Belum dicoba di Rumahweb |

Perbarui tabel ini setiap akhir phase. Sebuah fitur baru boleh ditandai selesai
bila alur bisnisnya berjalan dan tesnya lolos, bukan ketika tampilannya jadi.
