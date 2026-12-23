# Phase 1: Arsitektur

## 1. Prinsip utama

**Satu fakta lapangan, dua harga.** Jumlah semen, hari kerja, dan ritase dicatat
satu kali. Biaya internal dan harga klien adalah dua nilai yang menempel pada
fakta yang sama, disimpan di tabel terpisah. Dengan begitu konteks internal dan
eksternal tidak menggandakan aplikasi, dan volume yang dilihat klien selalu
bisa ditelusuri ke catatan lapangan yang sama.

## 2. Pendekatan yang dipertimbangkan

### Antarmuka

| Pilihan | Kelebihan | Kekurangan |
|---|---|---|
| **A. Livewire 4 + komponen Blade sendiri (dipilih)** | Satu bahasa (PHP), tampilan sepenuhnya milik CONNEXIS, Node.js hanya untuk build | Setiap interaksi memakai satu proses PHP, sehingga perlu disiplin (lihat bagian 8) |
| B. Inertia + React | Interaksi paling luwes | Dua bahasa untuk dirawat, lebih banyak kode per layar |
| C. Filament 5 | Paling cepat untuk CRUD | Pola tampilannya sudah tertentu. Buku Material, grid absensi, dan portal klien akan sering melawan pola itu |

### Modularisasi

| Pilihan | Alasan |
|---|---|
| **A. `app/Modules` dengan registry sendiri (dipilih)** | Kebutuhannya kecil (satu kelas per modul), tidak menambah dependensi, tetap di struktur Laravel |
| B. Paket `nwidart/laravel-modules` | Matang, tetapi membawa struktur dan perintah sendiri yang harus diikuti |
| C. Microservices | Tidak sesuai skala, dan tidak bisa berjalan di shared hosting |

## 3. Arsitektur sistem

```mermaid
flowchart TB
    subgraph pengguna["Pengguna"]
        internal["Tim internal"]
        klien["Klien"]
    end
    subgraph hosting["Shared hosting Rumahweb"]
        web["Livewire dan Blade"]
        portal["Portal klien"]
        modul["Modul bisnis"]
        pendukung["Modul pendukung"]
        core["Core"]
        db[("MariaDB")]
        berkas[("Berkas privat, di luar public_html")]
        cron["Cron cPanel"]
    end
    cadangan[("Backup di luar hosting")]
    internal --> web --> modul
    klien --> portal --> core
    modul --> pendukung --> core
    modul --> core
    core --> db
    core --> berkas
    cron --> core
    core -.->|"setiap malam"| cadangan
```

Lapisan di dalam setiap modul:

| Lapisan | Tugas | Tidak boleh |
|---|---|---|
| `Livewire/`, `Http/` | Menerima input, memeriksa izin, menampilkan hasil | Menghitung stok, upah, atau harga |
| `Actions/` | Satu kelas per proses bisnis, membuka transaksi database | Mengenal HTTP atau tampilan |
| `Models/`, `Queries/` | Relasi, casting, query laporan | Menyentuh tabel modul lain |
| `Contracts/`, `Events/` | Pintu resmi untuk modul lain | Membocorkan model internal |

Repository terpisah tidak dibuat untuk setiap model. Eloquent sudah menjadi
lapisan akses data. Kelas di `Queries/` hanya dibuat untuk query laporan yang
rumit, misalnya saldo berjalan Buku Material.

## 4. Pembagian modul

| Kelompok | Komponen | Tanggung jawab |
|---|---|---|
| **Core** (dipakai bersama) | Access | Pengguna, peran, izin, keanggotaan proyek |
| | Projects | Proyek, klien, proyek aktif |
| | ModuleRegistry | Daftar modul, menu, aktif/nonaktif |
| | Settings | Pengaturan per perusahaan atau proyek, dengan tanggal berlaku |
| | Approval | Alur persetujuan bertingkat |
| | Documents | Unggah, versi, akses, dan riwayat dokumen |
| | Numbering | Nomor dokumen (PO, bon, slip) |
| | Audit | Jejak perubahan yang tidak bisa diubah |
| | Pricing | Biaya internal, harga klien, aturan markup |
| | Catalog | Barang, kategori, satuan, vendor |
| | Reporting | Ekspor Excel, PDF, dan cetak |
| | Notifications | Notifikasi dalam aplikasi dan email |
| **Pendukung** (dipakai beberapa modul) | Procurement | Permintaan, PO, penerimaan barang |
| | Inventory | Gudang, buku besar stok, saldo |
| **Bisnis** (bisa diaktifkan per proyek) | Material | Permintaan material, pemakaian, Buku Material, stok minimum |
| | Workforce | Pekerja, absensi, lembur, kasbon, upah |
| | Equipment | Unit alat, sewa, peminjaman, kondisi, riwayat |
| | Logistics | Order angkutan, tarif, pembayaran |

Dua keputusan penting di sini:

- **Satu katalog barang untuk material dan alat.** Kategori yang diminta
  (material utama, material pendukung, alat utama, alat pendukung) masuk ke satu
  formulir permintaan. Setelah barang diterima, barang yang dilacak per jumlah
  masuk ke buku stok, sedangkan yang dilacak per unit menjadi unit alat.
- **Procurement dan Inventory dibuat minimal.** Keduanya hanya melayani empat
  modul awal. Procurement menjadi dasar bagi modul Procurement Management nanti.

## 5. Ketergantungan modul

```mermaid
flowchart TD
    Material --> Procurement
    Material --> Inventory
    Equipment --> Procurement
    Equipment --> Inventory
    Procurement --> Inventory
    Inventory --> Core
    Workforce --> Core
    Logistics --> Core
```

Aturan, diperiksa otomatis dengan Deptrac:

1. Modul bisnis tidak boleh saling bergantung.
2. Core tidak boleh mengenal modul mana pun. Modul yang memanggil Core, bukan
   sebaliknya.
3. Modul lain hanya boleh diakses lewat `Contracts/` dan `Events/`.

## 6. Struktur folder

```text
app/
  Core/
    Access/  Approval/  Audit/  Catalog/  Documents/  ModuleRegistry/
    Notifications/  Numbering/  Pricing/  Projects/  Reporting/  Settings/
  Modules/
    Procurement/  Inventory/
    Material/
      MaterialModule.php           identitas, izin, menu, dependensi
      MaterialServiceProvider.php  memuat rute, migrasi, view
      Actions/  Contracts/  Events/  Livewire/  Models/  Policies/  Queries/
      Database/{Factories,Migrations,Seeders}/
      Resources/views/
      routes.php
    Workforce/  Equipment/  Logistics/
config/modules.php                 daftar modul yang terpasang
resources/views/components/        design system bersama
tests/Feature/{Core,Material,...}  tes per modul
```

Semua tetap berada di `app/`, sehingga autoload dan alat Laravel bekerja tanpa
konfigurasi tambahan.

## 7. Registrasi modul

Setiap modul mendeskripsikan dirinya dalam satu kelas:

```php
final class LogisticsModule extends ModuleDefinition
{
    public function key(): string { return 'logistics'; }

    public function dependencies(): array { return []; }

    public function permissions(): array
    {
        return ['logistics.view', 'logistics.create', 'logistics.approve', 'logistics.export'];
    }

    public function navigation(): array
    {
        return [NavItem::make('Angkutan', route: 'logistics.orders.index', permission: 'logistics.view')];
    }
}
```

- `config/modules.php` menentukan modul yang **terpasang**.
- Tabel `modules` dan `project_modules` menentukan modul yang **aktif** untuk
  perusahaan dan per proyek.
- Menu dibentuk dari modul aktif dikalikan izin pengguna.
- Rute modul nonaktif menjawab 404. Datanya tetap tersimpan.
- Modul tidak bisa dimatikan selama modul lain yang aktif membutuhkannya.

## 8. Penyesuaian untuk shared hosting Rumahweb

| Kebutuhan | Keputusan |
|---|---|
| Database | MariaDB dengan InnoDB. Tidak memakai fitur khusus PostgreSQL |
| Pekerjaan latar belakang | Koneksi antrean `deferred`: berjalan setelah respons terkirim, tanpa worker |
| Tugas terjadwal | Satu cron `schedule:run`. Semua jadwal ditempatkan di menit 0, 15, 30, atau 45 supaya tidak terlewat |
| PDF | Dompdf (murni PHP). Tidak memakai Chromium |
| Excel | `maatwebsite/excel`, dengan rentang tanggal wajib supaya memori terkendali |
| Session dan cache | Database. Tidak bergantung pada Redis |
| Aset tampilan | Dibangun sebelum deploy. Server tidak membutuhkan Node.js |
| Lampiran | Disimpan di luar `public_html`. Foto dikompresi saat diunggah untuk menghemat ruang |
| Batas proses PHP | Tanpa polling. Pencarian memakai jeda. Grid absensi dikirim sekali, bukan per sel |
| Backup | Setiap malam: dump database dan lampiran baru dikirim ke penyimpanan di luar hosting. Pemulihan diuji sebelum aplikasi dipakai |

**Penempatan.** Buat subdomain, misalnya `app.namaperusahaan.com`, dengan document
root `connexis/public`. Kode aplikasi tetap di luar `public_html`, dan tidak ada
file yang perlu dipindah.

**Pembaruan aplikasi.** Paket rilis dibuat di luar server (`composer install
--no-dev` dan `npm run build`), lalu dikirim lewat SSH port 2223 (Medium ke atas)
atau File Manager. Urutannya: mode pemeliharaan, backup, kirim file, migrasi, buat
ulang cache, buka kembali.

**Tanda perlu pindah ke VPS:** pengguna aktif bersamaan mendekati batas entry
process, atau laporan rutin melewati batas waktu PHP. Kode tidak perlu diubah,
cukup konfigurasi antrean dan cache.

## 9. Titik integrasi

Modul terhubung dengan dua cara: memanggil contract milik lapisan di bawahnya,
atau mengirim event yang didengar lapisan di atasnya.

| Kejadian | Cara | Akibat |
|---|---|---|
| Dokumen disetujui atau ditolak | Core mengirim `ApprovalCompleted` | Modul pemilik dokumen mengubah statusnya |
| Barang diterima | Procurement memanggil `StockRecorder` milik Inventory | Stok masuk tercatat |
| Unit alat diterima | Procurement mengirim `GoodsReceived` | Equipment membuat unit alat |
| Barang keluar | Inventory memanggil `CostRecorder` milik Core | Biaya material tercatat |
| Barang dikembalikan ke gudang | Inventory memanggil `CostRecorder` | Biaya material berkurang dengan nilai yang sama |
| Upah disetujui | Workforce memanggil `CostRecorder` | Biaya tenaga kerja tercatat |
| Pemakaian alat atau masa sewa dikonfirmasi | Equipment memanggil `CostRecorder` | Biaya alat tercatat |
| Angkutan selesai | Logistics memanggil `CostRecorder` | Biaya angkutan tercatat |

Perubahan stok dan uang diproses **langsung di transaksi database yang sama**,
sehingga semuanya berhasil atau semuanya batal. Notifikasi dan email diproses
setelah transaksi selesai.

## 10. Strategi pengembangan modul berikutnya

Modul baru cukup membuat folder di `app/Modules`, mendaftarkan kelasnya, dan
memakai pintu yang sudah ada:

| Modul mendatang | Sumber data |
|---|---|
| Laporan Harian | Contract `DailyActivityProvider` yang diimplementasikan keempat modul |
| Progres Proyek | Laporan Harian dan pemakaian material |
| Anggaran dan Pengendalian | `cost_entries` dibandingkan dengan rencana anggaran |
| Laporan Keuangan Proyek | `cost_entries` dan `charge_entries` |
| Penjadwalan | Proyek dan ketersediaan alat |
| Manajemen Vendor | Tabel `vendors` di Catalog dan riwayat PO |
| Procurement Management | Memperluas modul Procurement |

`DailyActivityProvider` belum dibuat sekarang. Contract itu ditambahkan saat
Laporan Harian dikerjakan, supaya bentuknya mengikuti kebutuhan nyata.

## 11. Antarmuka

Lihat [pratinjau tampilan](ui/pratinjau-ui.html). Aturannya:

- **Warna.** Hijau petrol untuk identitas dan navigasi. Kuning keselamatan
  *hanya* untuk hal yang menunggu tindakan pengguna, supaya selalu berarti sama.
- **Huruf.** Archivo, dengan angka tabular agar kolom rupiah dan volume sejajar.
- **Beranda** dibuka dengan garis waktu hari kerja: jam kerja per golongan,
  lembur, dan kiriman yang dijadwalkan.
- **Satu pola untuk fungsi yang sama**: satu komponen tabel, satu filter, satu
  formulir transaksi, satu tampilan status.
- **Ponsel.** Absensi, penerimaan barang, dan unggah foto dirancang untuk layar
  ponsel karena dikerjakan di lapangan. Isian absensi disimpan sementara di
  ponsel, sehingga tidak hilang bila sinyal putus saat mengirim.
- **Bahasa** mengikuti istilah lapangan: bon, surat jalan, kasbon, rit.

## 12. Dependensi yang diusulkan

Semua sudah dicek mendukung Laravel 13 dan PHP 8.3. Pemasangannya menunggu
persetujuan rancangan ini.

| Paket | Kegunaan |
|---|---|
| `livewire/livewire` 4 | Antarmuka interaktif |
| `laravel/fortify` 1 | Login, reset kata sandi, verifikasi dua langkah |
| `spatie/laravel-permission` 8 | Peran dan izin |
| `barryvdh/laravel-dompdf` 3 | PDF |
| `maatwebsite/excel` 4 | Excel |
| `larastan/larastan` 3, `deptrac/deptrac` 4 (dev) | Analisis statis dan batas modul |

`composer.json` akan mengunci platform ke PHP 8.3 supaya hasil instalasi selalu
bisa berjalan di hosting.

## 13. Pengujian

| Jenis | Cakupan |
|---|---|
| Unit | Rumus upah, lembur, markup, rata-rata bergerak, pembulatan |
| Feature | Setiap Action, alur persetujuan, dan izin per peran |
| Integritas (MariaDB) | Dua pengeluaran stok bersamaan, potongan kasbon ganda, pembatalan |
| Kebocoran harga | Semua halaman dan ekspor klien diperiksa tidak memuat biaya internal |
| Batas modul | Deptrac pada setiap perubahan |

## 14. Rencana pengembangan

Setiap tahap menghasilkan sesuatu yang bisa dicoba.

| Tahap | Isi | Selesai bila |
|---|---|---|
| 2a | Login, peran, proyek, registry modul, design system | Admin dapat membuat proyek dan mengatur akses |
| 2b | Dokumen, audit, pengaturan, persetujuan, penomoran, katalog | Dokumen contoh dapat diajukan dan disetujui |
| 2c | Uji pasang di Rumahweb | Aplikasi, cron, PDF, unggah, dan pemulihan backup terbukti jalan di hosting |
| 3a | Pricing, Procurement, Inventory, Material | Permintaan sampai Buku Material berjalan utuh |
| 3b | Workforce | Absensi sampai slip upah mingguan berjalan utuh |
| 3c | Equipment | Siklus hidup alat berjalan utuh |
| 3d | Logistics dan portal klien | Order angkutan sampai pembayaran, dan klien melihat harga eksternal |
| 4 dan 5 | Integrasi dan QA | Lihat bagian 13 |

Uji pasang sengaja ditempatkan di tahap 2c. Masalah hosting lebih murah
ditemukan sebelum modul besar dibangun.
