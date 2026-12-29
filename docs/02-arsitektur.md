# Phase 1: Arsitektur

## 1. Prinsip utama

**Satu fakta lapangan, dua harga.** Jumlah semen, hari kerja, dan ritase dicatat
satu kali. Biaya internal dan harga klien adalah dua nilai yang menempel pada
fakta yang sama, disimpan di tabel terpisah.

**Aplikasi internal, dokumen dua versi.** CONNEXIS hanya dipakai karyawan
perusahaan. Tidak ada akun, portal, atau halaman untuk klien. Yang keluar dari
perusahaan hanyalah PDF versi eksternal yang diterbitkan petugas berwenang.
Lihat bagian 9.

## 2. Pendekatan yang dipertimbangkan

### Antarmuka

| Pilihan | Kelebihan | Kekurangan |
|---|---|---|
| **A. Livewire 4 + komponen Blade sendiri (dipilih)** | Satu bahasa (PHP), tampilan sepenuhnya milik CONNEXIS, Node.js hanya untuk build | Setiap interaksi memakai satu proses PHP, sehingga perlu disiplin (lihat bagian 8) |
| B. Inertia + React | Interaksi paling luwes | Dua bahasa untuk dirawat, lebih banyak kode per layar |
| C. Filament 5 | Paling cepat untuk CRUD | Pola tampilannya sudah tertentu. Buku Material, grid absensi, dan laporan dua versi akan sering melawan pola itu |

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
        internal["Tim internal, wajib login"]
    end
    subgraph hosting["Shared hosting Rumahweb"]
        web["Livewire dan Blade"]
        modul["Modul bisnis"]
        pendukung["Modul pendukung"]
        core["Core"]
        db[("MariaDB")]
        berkas[("Berkas privat, di luar public_html")]
        cron["Cron cPanel"]
    end
    cadangan[("Backup di luar hosting")]
    internal --> web --> modul
    modul --> pendukung --> core
    modul --> core
    core --> db
    core --> berkas
    cron --> core
    core -.->|"setiap malam"| cadangan
    core -->|"PDF eksternal"| klien["Klien, menerima dokumen saja"]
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
| | Projects | Proyek, data pemberi kerja, proyek aktif |
| | ModuleRegistry | Daftar modul, menu, aktif/nonaktif |
| | Settings | Pengaturan per perusahaan atau proyek, dengan tanggal berlaku |
| | Approval | Alur persetujuan bertingkat |
| | Documents | Unggah, versi, akses, dan riwayat dokumen |
| | Numbering | Nomor dokumen (PO, bon, slip) |
| | Audit | Jejak perubahan yang tidak bisa diubah |
| | Pricing | Harga acuan internal dan aturan margin |
| | Costing | Biaya internal proyek dan harga klien yang dihitung darinya |
| | Catalog | Barang, kategori, satuan, vendor |
| | Reporting | PDF versi internal dan eksternal, Excel, cetak, arsip terbitan |
| | Notifications | Notifikasi dalam aplikasi dan email |
| | Backup | Cadangan dan pemulihan database serta dokumen |
| | System | Pemeriksaan server dan pekerjaan terjadwal |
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
    Access/  Approval/  Audit/  Backup/  Catalog/  Costing/  Documents/  ModuleRegistry/
    Notifications/  Numbering/  Pricing/  Projects/  Reporting/  Settings/  System/
  Modules/
    Procurement/  Inventory/
    Material/
      MaterialModule.php           identitas, izin, menu, dependensi
      Actions/  Contracts/  Events/  Livewire/  Models/  Policies/  Queries/
      Database/{Factories,Migrations,Seeders}/
      Resources/views/
      routes.php                   alamat halaman di bawah proyek/{project}
      routes.company.php           alamat halaman untuk seluruh perusahaan, bila ada
    Workforce/  Equipment/  Logistics/
config/modules.php                 daftar modul yang terpasang
resources/views/components/        design system bersama
resources/deploy/                  pembuat paket rilis dan skrip pemasangan
tests/Feature/{Core,Material,...}  tes per modul
```

Semua tetap berada di `app/`, sehingga autoload dan alat Laravel bekerja tanpa
konfigurasi tambahan. Subfolder hanya dibuat saat ada isinya.

## 7. Registrasi modul

Setiap modul mendeskripsikan dirinya dalam satu kelas:

```php
final class LogisticsModule extends ModuleDefinition
{
    public function key(): string { return 'logistics'; }

    public function name(): string { return 'Logistik'; }

    public function dependencies(): array { return []; }

    public function permissionGroups(): array
    {
        // Peran di sini hanya nilai awal. Setelah itu izinnya diatur dari halaman Peran dan izin.
        return [new PermissionGroup('logistics', 'Logistik',
            view: [DefaultRole::ProjectManager, DefaultRole::LogisticsOfficer],
            manage: [DefaultRole::LogisticsOfficer],
            approve: [DefaultRole::ProjectManager, DefaultRole::FinanceOfficer],
        )];
    }

    public function navigation(): array
    {
        return [new NavItem('Angkutan', 'logistics.orders.index', 'logistics.view', 'truck')];
    }
}
```

- `CoreServiceProvider` memuat `routes.php`, `Database/Migrations`, dan
  `Resources/views` milik setiap modul terpasang, sehingga modul tidak
  membutuhkan service provider sendiri.
- Rute modul otomatis berada di `proyek/{project}` dan melewati tiga pemeriksaan:
  sudah masuk, boleh melihat proyek, dan modulnya aktif. Livewire mengulang
  pemeriksaan ini pada setiap aksi, jadi akses yang dicabut langsung berhenti.
- Data yang dipakai banyak proyek, misalnya pekerja, memakai `routes.company.php` dan
  `companyNavigation()`. Alamatnya tanpa `proyek/{project}` dan menunya ada di Data induk.
  Karena tidak ada proyek di alamatnya, modul harus menyaring sendiri data yang boleh dilihat.
- Nama izin selalu `{kelompok}.{view|manage|approve|export}`. Jalankan
  `php artisan connexis:sync` setelah menambah modul atau izin. Perintah ini hanya
  menambah peran dan izin baru, tidak mengubah yang sudah diatur admin.
- Periksa izin dengan `$user->can('logistics.manage', $project)`. Tanpa proyek,
  yang dihitung hanya peran tingkat perusahaan.

- `config/modules.php` menentukan modul yang **terpasang**.
- Tabel `modules` dan `project_modules` menentukan modul yang **aktif** untuk
  perusahaan dan per proyek.
- Menu dibentuk dari modul aktif dikalikan izin pengguna.
- Rute modul nonaktif menjawab 404, dengan halaman yang menyebutkan modul mana yang dimatikan.
  Datanya tetap tersimpan.
- Persetujuan dokumen milik modul nonaktif tidak tampil dan tidak bisa diputuskan. Semuanya kembali
  begitu modulnya diaktifkan. Modul tidak perlu mengurus ini sendiri, karena `ApprovalAuthority`
  mengenali pemilik setiap jenis dokumen dari `approvalTypes()`.
- Selain izin dan menu, modul dapat mendeklarasikan:

  | Metode | Isinya |
  |---|---|
  | `settings()` | Aturan yang bisa diubah dari halaman Pengaturan |
  | `approvalTypes()` | Dokumen yang perlu disetujui, dengan peran awalnya |
  | `reports()` | Laporan proyek yang bisa dicetak, dalam dua versi atau internal saja |
  | `costSource()` | Penjelasan biaya modul ini untuk rekap biaya proyek: nama dan satuannya, hari pencatatannya, dan apa yang belum tercatat |
  | `companyNavigation()` | Menu untuk halaman yang tidak terikat satu proyek |
  | `morphMap()` | Nama singkat model di database, supaya kelas bisa dipindah |
  | `listeners()` | Reaksi terhadap event dari Core atau modul yang dibutuhkannya |
  | `bindings()` | Kelas yang memenuhi contract milik modul ini |
  | `nightlyChecks()` | Pemeriksaan setiap malam, misalnya saldo stok |

- Yang bisa diaktifkan atau dimatikan hanya modul bisnis. Modul pendukung aktif
  dengan sendirinya selama ada modul aktif yang membutuhkannya.

### Memakai layanan Core dari modul

| Kebutuhan | Cara |
|---|---|
| Aturan yang bisa diubah (`Settings`) | `$settings->get('workforce.cash_advance.deduction_cap', $project, $tanggal)`. Selalu kirim tanggal transaksi, supaya catatan lama memakai aturan pada masanya |
| Nomor dokumen (`DocumentNumberer`) | `$numberer->next('PO', $project, $tanggal)` di dalam transaksi database |
| Margin (`PricingRules`) | `$rules->resolve($project, 'material', $item, $tanggal)`. Hasil kosong berarti harga klien belum bisa dihitung |
| Riwayat perubahan | Trait `RecordsChanges` pada model. Isi `auditVisibleWith()` bila memuat harga atau data pribadi. Ubah model satu per satu, karena perubahan massal lewat query tidak tercatat |
| Persetujuan | Model mengimplementasikan `Approvable`, didaftarkan di morph map, lalu `SubmitForApproval`. Status dokumen diubah modul sendiri saat menerima event `ApprovalCompleted`. Panelnya: `<livewire:approvals::approval-panel :subject="$model" />` |
| Kabar ke karyawan | `UserNotice`, dikirim setelah transaksi berhasil. Jangan memuat nominal atau data pribadi |
| Biaya proyek (`CostRecorder`) | `$costs->record($user, $project, 'material', $dokumen, $tanggal, $baris)` di dalam transaksi yang menimbulkan biaya. Harga klien langsung dihitung bila marginnya ada. Pembatalan memakai `reverse()`, bukan menghapus. Tanggal pembaliknya harus tanggal biaya asalnya bila catatan itu bisa dihitung ulang untuk tanggal yang sama. Kalau tidak, rekap periode lama menghitungnya dua kali |
| Lampiran, misalnya bon | Model mengimplementasikan `Attachable`, lalu `ManageAttachments`. Berkasnya menjadi dokumen proyek, jadi aturan aksesnya sama |
| Berkas milik seseorang, misalnya KTP | `PersonalFiles`. Berkasnya selalu terenkripsi dan tidak masuk daftar dokumen proyek. Modul yang memutuskan siapa yang boleh membuka |
| Laporan dua versi | Turunan `Report` dengan dua query terpisah: `internal()` dan `external()`. Yang kedua hanya boleh membaca volume dan `charge_entries` |

## 8. Penyesuaian untuk shared hosting Rumahweb

| Kebutuhan | Keputusan |
|---|---|
| Database | MariaDB dengan InnoDB. Tidak memakai fitur khusus PostgreSQL |
| Pekerjaan latar belakang | Koneksi antrean `deferred`: berjalan setelah respons terkirim, tanpa worker |
| Tugas terjadwal | Satu cron `schedule:run` setiap 15 menit, dan satu tugas (`RunMaintenance`) yang menentukan sendiri apa yang sudah waktunya. Pekerjaan yang terlewat dikejar pada cron berikutnya. Hanya `Schedule::call()`, karena `Schedule::command()` membutuhkan `proc_open` |
| PDF | Dompdf (murni PHP), tanpa akses internet dan tanpa skrip. Tidak memakai Chromium |
| Fungsi PHP yang diblokir | Tidak dipakai sama sekali, dijaga oleh tes. Berkas dikirim dengan `BinaryFileResponse`, bukan `Storage::download()` |
| Email | SMTP dari akun email cPanel, port 465 |
| Excel | `maatwebsite/excel`, dengan rentang tanggal wajib supaya memori terkendali |
| Ukuran laporan | PDF paling banyak 750 baris, Excel 10.000 baris, supaya tetap di bawah memori 256 MB. Bila lebih, pengguna diminta memperpendek periode atau memilih satu kategori |
| Session dan cache | Database. Tidak bergantung pada Redis |
| Aset tampilan | Dibangun sebelum deploy. Server tidak membutuhkan Node.js |
| Pengaman browser | Halaman tidak bisa ditampilkan di dalam situs lain, dan halaman yang sudah dibuka tidak disimpan browser. Setelah keluar, tombol Kembali hanya menampilkan halaman masuk |
| Lampiran | Disimpan di `storage/app/private`, di luar `public_html`, dan hanya dikirim lewat pemeriksaan izin. Foto diperkecil di browser sebelum diunggah |
| Data pribadi | NIK, alamat, KTP, dan dokumen bertingkat Data pribadi dienkripsi dengan `APP_KEY`. Berkas dienkripsi per potongan supaya hemat memori. Siapa pun yang mendapat salinan database atau folder berkas tanpa kunci itu tidak bisa membacanya |
| Batas unggah | Mengikuti yang terkecil antara pengaturan perusahaan dan `upload_max_filesize` server. Naikkan nilai PHP itu lewat cPanel |
| Batas proses PHP | Tanpa polling. Pencarian memakai jeda. Grid absensi dikirim sekali, bukan per sel |
| Backup | Setiap malam: dump database dibuat dengan PHP, lalu dikunci dengan AES-256. Database dan lampiran baru dikirim ke disk di luar hosting bila `BACKUP_DISK` diisi. Setiap pemulihan memeriksa jumlah baris tiap tabel, dan `--uji` mencobanya di database lain |
| Pemantauan | Halaman Server di Pengaturan. Admin diberi tahu di beranda bila cron atau cadangan berhenti |

**Penempatan.** Buat subdomain, misalnya `app.namaperusahaan.com`, dengan document
root `connexis/public`. Kode aplikasi tetap di luar `public_html`, dan tidak ada
file yang perlu dipindah.

**Pembaruan aplikasi.** Paket rilis dibuat di luar server dengan `composer release`, lalu
diunggah dan dipasang oleh `pasang.sh`. Urutannya: tutup aplikasi, cadangkan, tukar folder,
migrasi, buat ulang cache, buka kembali. Bila gagal, versi lama dan datanya dikembalikan.
Langkahnya ada di [panduan pemasangan](06-pemasangan-rumahweb.md).

**Tanda perlu pindah ke VPS:** pengguna aktif bersamaan mendekati batas entry
process, atau laporan rutin melewati batas waktu PHP. Kode tidak perlu diubah,
cukup konfigurasi antrean dan cache.

### Banyak orang menyimpan bersamaan

- Koneksi database memakai tingkat isolasi `READ COMMITTED`. Dengan bawaan MySQL dan
  MariaDB, petugas yang baru selesai menunggu kunci masih membaca stok lama.
- Dokumen gudang mengunci semua saldo barangnya sekaligus, urut `id`, **sebelum** mengambil
  nomor. Dengan begitu dua petugas saling menunggu, bukan saling mengunci.
- Aksi yang mengubah stok, nomor, atau persetujuan memakai `DB::transaction(..., attempts: n)`,
  jadi tabrakan yang tersisa diulang otomatis. Karena bisa berulang, isi transaksi harus
  membaca ulang datanya, dan kabar hanya dikirim setelah transaksi berhasil.
- Bila tetap gagal, pengguna melihat pesan untuk mencoba lagi dan tidak ada data yang tersimpan
  setengah.
- Absensi mengunci pekerjanya, urut `id`. Dengan begitu dua proyek yang mencatat orang yang
  sama pada hari yang sama tetap tidak bisa melebihi satu hari kerja. Halaman juga mengirim isi
  sebelum diubah, jadi pengawas kedua diberi tahu, bukan menimpa isian pengawas pertama.
- Lembur mengunci pekerja yang sama. Karena itu satu orang tidak bisa masuk dua lembur, dan
  absensinya tidak bisa dihapus saat ia sedang dipilih.
- Upah mengunci periodenya, lalu semua pekerjanya urut `id`, lalu kasbon mereka, dan menghitung
  ulang setelah itu. Absensi, jam lembur, dan kasbon mengunci pekerja yang sama lebih dulu, jadi
  tidak ada yang berubah di antara perhitungan dan slip. Halaman mengirim sidik jari angka yang
  dilihat pengguna. Bila angkanya sudah lain, pengajuannya ditolak.

### Bila sesuatu gagal

- **Sinyal putus atau server terganggu.** Isian tetap di layar, pesannya muncul di atas dialog, dan
  tombolnya bisa ditekan lagi. Livewire sudah mematikan tombol kirim sendiri selama menyimpan. Jangan
  menambahkan `wire:loading.attr="disabled"` pada tombol `type="submit"`, karena tombolnya akan tetap
  mati setelah permintaan gagal. Ada tes yang menjaganya.
- **Unggahan putus.** Pengunggahan dihentikan dan berkas yang sama bisa dipilih lagi. Berkas yang
  sudah diterima server sebelumnya tetap dipakai, dan namanya yang tampil.
- **Ruang disk habis.** Berkas dianggap tersimpan hanya bila ukurannya sama dengan aslinya. Bila
  tidak, sisanya dihapus dan datanya tidak dicatat. Cadangan yang tidak muat juga dilaporkan gagal.
- **Alamat rusak.** Tanggal, daftar, atau huruf yang salah di alamat membuat halaman terbuka tanpa
  saringan itu, bukan galat.
- **Halaman galat** berbahasa Indonesia dan tidak memuat rincian teknis. Rinciannya di `storage/logs`.

## 9. Dokumen dua versi

Isi volume, tanggal, dan hari kerja **selalu sama** di kedua versi. Yang berbeda
hanya harga dan kolom yang bersifat rahasia.

| Dokumen | Versi internal | Versi eksternal |
|---|---|---|
| Rekap biaya proyek, semua bidang | Biaya, yang ditanggung perusahaan, harga klien, selisih | Volume dan harga klien |
| Rekap biaya folder | Semua proyek dalam satu folder berdampingan | **Tidak tersedia** |
| Buku Material | Volume, vendor, nilai stok | Volume saja |
| Rekap pemakaian material | Biaya, harga klien, selisih, susut | Volume dan harga klien |
| Rekap kehadiran | Semua pekerja: hari kerja, izin, sakit, alpa, tarif, upah | Golongan Eksternal: hari kerja dan jabatan |
| Rekap lembur | Semua pekerja: jam aktual, pekerjaan, nomor surat, upah lembur | Golongan Eksternal: jam aktual dan jabatan |
| Rekap alat | Biaya, harga klien, selisih, dan hari kerja setiap unit dengan kepemilikannya | Hari dan jam pakai, dan harga klien |
| Pemakaian alat per unit | Hari dipakai, menganggur, rusak, dan tanpa catatan | **Tidak tersedia** |
| Pesanan sewa alat | Satu versi, dikirim ke vendor | |
| Berita acara serah terima alat | Satu versi tanpa harga, ditandatangani kedua pihak | |
| Order angkutan | Satu versi untuk pelaksana, dan satu lembar tanpa tarif untuk sopir | |
| Rekap angkutan | Rute, pelaksana, tarif, biaya, dan pembayaran. Tanpa harga klien dan margin | Tanggal, jenis, muatan, volume, dan harga klien |
| Rekap upah, rekap kasbon, rekap margin | Ada | **Tidak tersedia** |
| Slip upah, tanda terima upah, tanda terima kasbon | Satu versi, untuk pekerja dan arsip kantor | **Tidak tersedia** |
| Surat perintah kerja lembur | Satu versi tanpa upah, ditandatangani pekerja | |
| Permintaan barang | Ada | Tidak tersedia |
| Purchase order | Satu versi, dikirim ke vendor | |

Pengaman supaya versi internal tidak terkirim ke klien:

1. **Sumber data terpisah.** Setiap laporan punya dua kelas query. Kelas eksternal
   hanya membaca `charge_entries` dan data volume, sehingga biaya, upah, kasbon,
   vendor, dan margin tidak pernah sampai ke templat.
2. **Tidak ada versi bawaan.** Pengguna harus memilih versi setiap kali mencetak.
3. **Penanda jelas.** Versi internal memuat tulisan *Internal, tidak untuk
   diedarkan* di setiap halaman. Nama berkas diawali `INTERNAL_` atau `EKSTERNAL_`.
4. **Izin terpisah** untuk mencetak masing-masing versi.
5. **Arsip terbitan.** Setiap PDF eksternal disimpan persis seperti saat
   diterbitkan, lengkap dengan nomor, penerbit, dan waktunya.

Yang diarsipkan hanya versi eksternal. Versi internal dibuat ulang dari data terbaru setiap
kali dibuka. PDF eksternal yang memuat harga tidak bisa dibuat selama masih ada biaya tanpa
margin.

Excel hanya tersedia untuk versi internal, karena isinya mudah diubah setelah
dikirim.

Laporan yang tidak punya versi eksternal memakai kelas dasar `InternalReport`. Versi
eksternalnya tidak bisa diminta lewat alamat mana pun, oleh peran apa pun.

Teks bebas yang diketik untuk rekan kerja, misalnya keterangan absensi dan pekerjaan lembur,
tidak ikut ke versi eksternal. Alasan tidak hadir juga tidak, karena menyangkut kesehatan.

Upah di rekap kehadiran dan rekap lembur dihitung kelas yang sama dengan slip upah
(`WageBases` dan `PayslipLineSet`), jadi rumus dan pembulatannya sama. Rekap itu memakai tarif
yang tercatat saat laporan dibuat, termasuk untuk minggu yang upahnya belum diajukan. Bila tarif
diubah dengan tanggal mundur setelah upah disetujui, slipnya tetap dan rekap kehadirannya
berubah. Angka yang sah untuk pembayaran ada di rekap upah, yang membaca slip yang disetujui.

Rekap alat memakai pemeriksaan tambahan sebelum versi eksternalnya dibuat, lewat `Report::gap()`.
PDF ditolak selama ada hari pakai tanpa tarif internal atau masa sewa yang biayanya belum
dicatat, karena harganya akan kurang tanpa ada yang menyadari. Halaman Laporan menyebutkan alat
dan nomor sewanya.

Rekap angkutan memakai pemeriksaan yang sama. PDF eksternalnya ditolak selama ada order yang sudah
lewat tanggalnya tetapi volumenya belum dicatat. Asal dan tujuan tidak ikut ke versi eksternal,
karena lokasi muat sering kali gudang pemasok.

### Rekap biaya proyek

Rekap ini milik Core (`App\Core\Costing`), karena menjumlahkan biaya semua modul. Modul baru
otomatis ikut begitu mencatat biaya lewat `CostRecorder`. Bila biayanya tidak dihitung dalam satuan
barang, atau baru dicatat belakangan, modul itu menambahkan `costSource()`.

- Versi internal dibaca `ProjectCosts`, dan versi eksternal dibaca `ClientCharges`, yang hanya
  membuka `charge_entries`.
- Satu barang atau pekerjaan menjadi satu baris. Harga satuan tidak ditampilkan karena bisa berubah
  di tengah periode. Harga satuan ada di Excel dan di rekap setiap bidang.
- Saringan kategori dan nama tidak tersedia, karena upah tidak punya kategori barang dan akan hilang
  dari jumlahnya tanpa ada yang menyadari.
- Biaya modul yang sudah dimatikan tetap dihitung, dan yang belum selesai dicatat di modul itu tetap
  menahan PDF eksternal. Halamannya meminta modul itu diaktifkan dulu.
- PDF eksternal ditolak selama ada upah yang belum disetujui, biaya sewa atau volume angkutan yang
  belum dicatat, hari pakai alat tanpa tarif, atau biaya tanpa harga klien. Versi internal tetap bisa dibuka dan
  menyebutkan apa yang belum masuk.

Rekap biaya folder (`FolderCosts`) hanya memuat proyek yang boleh dibuka pembacanya, dan mengatakan
bila daftarnya dibatasi. Setiap proyek punya kontrak, nomor, dan arsip sendiri, jadi PDF untuk klien
tetap diterbitkan per proyek.

Yang sudah ada: rekap biaya proyek, rekap biaya folder, Buku Material, rekap pemakaian material, rekap kehadiran, rekap lembur, rekap
upah, rekap kasbon, rekap alat, pemakaian alat per unit, dan rekap angkutan. Laporan lain dibuat bersama modulnya.

Batas satu PDF adalah 750 baris, dan Excel 10.000 baris. Rekap kehadiran 720 baris memerlukan
sekitar 5 detik dan tambahan memori 135 MB di server pengembangan. Slip untuk 200 pekerja sekaligus
menjadi 100 halaman, dengan waktu dan memori yang hampir sama.

## 10. Titik integrasi

Modul terhubung dengan dua cara: memanggil contract milik lapisan di bawahnya,
atau mengirim event yang didengar lapisan di atasnya.

| Kejadian | Cara | Akibat |
|---|---|---|
| Dokumen disetujui atau ditolak | Core mengirim `ApprovalCompleted` | Modul pemilik dokumen mengubah statusnya |
| Barang diterima | Procurement memanggil `StockRecorder` milik Inventory | Stok masuk tercatat |
| Unit alat diterima | Procurement mengirim `GoodsReceived` | Equipment membuat satu unit per alat, di transaksi yang sama |
| Penerimaan alat dibatalkan | Procurement mengirim `GoodsReceiptCancelled` | Unitnya ikut batal. Ditolak bila unitnya sudah bergerak |
| Permintaan alat dipenuhi tanpa pembelian | Equipment memanggil `FulfilsRequests` milik Procurement | Permintaan berkurang karena alat dikirim dari gudang atau disewa |
| Barang keluar | Inventory memanggil `CostRecorder` milik Core | Biaya material tercatat |
| Barang dikembalikan ke gudang | Inventory memanggil `CostRecorder` | Biaya material berkurang dengan nilai yang sama |
| Upah disetujui | Workforce memanggil `CostRecorder` per jabatan, tanpa nama pekerja | Biaya tenaga kerja tercatat pada hari terakhir periodenya |
| Upah yang disetujui dibatalkan sebelum dibayar | Workforce memanggil `reverse()` | Biaya dan potongan kasbon dibalik di hari terakhir minggu itu |
| Pemakaian alat milik sendiri dicatat | Equipment memanggil `CostRecorder` | Biaya tercatat pada hari itu. Perubahan membalik yang lama |
| Biaya sewa dicatat | Equipment memanggil `CostRecorder` | Biaya tercatat pada hari terakhir periodenya |
| Volume angkutan dicatat | Logistics memanggil `CostRecorder` per muatan | Biaya tercatat pada hari selesainya, menurut volume aktual |
| Catatan volume dibatalkan | Logistics memanggil `reverse()` | Biaya dan harga kliennya dibalik di tanggal yang sama |

Perubahan stok dan uang diproses **langsung di transaksi database yang sama**,
sehingga semuanya berhasil atau semuanya batal. Notifikasi dan email diproses
setelah transaksi selesai.

## 11. Strategi pengembangan modul berikutnya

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

## 12. Antarmuka

Lihat [pratinjau tampilan](ui/pratinjau-ui.html). Aturannya:

- **Warna.** Hijau petrol untuk identitas dan navigasi. Kuning keselamatan
  *hanya* untuk hal yang menunggu tindakan pengguna, supaya selalu berarti sama.
- **Huruf.** Archivo, dengan angka tabular agar kolom rupiah dan volume sejajar.
- **Folder proyek.** Proyek yang berkaitan, misalnya SD dan SMP dari satu sekolah, disatukan di
  daftar proyek dan di pemilih proyek. Folder hanya menata daftar. Hak akses, biaya, dan
  laporan tetap per proyek, jadi folder tidak pernah membuka proyek yang tidak boleh dilihat.
- **Beranda** dibuka dengan garis waktu. Sekarang isinya jadwal proyek. Setelah
  modulnya ada, garis waktu ini memuat jam kerja per golongan, lembur, dan kiriman.
- **Satu pola untuk fungsi yang sama**: satu komponen tabel, satu filter, satu
  formulir transaksi, satu tampilan status.
- **Ponsel.** Absensi, penerimaan barang, dan unggah foto dirancang untuk layar
  ponsel karena dikerjakan di lapangan. Isian absensi disimpan sementara di
  ponsel, sehingga tidak hilang bila sinyal putus saat mengirim.
- **Angka di menu.** Kuning berarti menunggu keputusan pengguna. Abu-abu berarti
  kabar yang belum dibaca. Angka diperbarui saat halaman dibuka, tanpa polling.
- **Bahasa** mengikuti istilah lapangan: bon, surat jalan, kasbon, rit.
- **Tanggal dan jam** selalu tampil dalam format Indonesia (23 Des 2026, 17.00),
  tidak bergantung pada bahasa browser.

## 13. Dependensi

| Paket | Kegunaan | Status |
|---|---|---|
| `livewire/livewire` 4 | Antarmuka interaktif | Terpasang |
| `laravel/fortify` 1 | Login dan reset kata sandi | Terpasang |
| `spatie/laravel-permission` 8 | Peran dan izin | Terpasang |
| `larastan/larastan` 3, `deptrac/deptrac` 4 (dev) | Analisis statis dan batas modul | Terpasang |
| `barryvdh/laravel-dompdf` 3 | PDF | Terpasang |
| Adaptor penyimpanan luar, misalnya `league/flysystem-aws-s3-v3` | Salinan cadangan di luar hosting | Menunggu pilihan tempat penyimpanan (pertanyaan 19) |
| `maatwebsite/excel` 4 | Excel | Terpasang |

Verifikasi dua langkah tidak dipakai, sesuai arahan. Fortify mendukungnya bila
nanti dibutuhkan. Pengamannya saat ini: kata sandi minimal 10 karakter dengan huruf
dan angka, 5 kali percobaan masuk per menit, dan akun yang dinonaktifkan langsung
kehilangan akses.

`composer.json` mengunci platform ke PHP 8.3 supaya hasil instalasi selalu bisa
berjalan di hosting.

## 14. Pengujian

| Jenis | Cakupan |
|---|---|
| Unit | Rumus upah, lembur, markup, rata-rata bergerak, pembulatan |
| Feature | Setiap Action, alur persetujuan, dan izin per peran |
| Integritas | Pembatalan, potongan ganda, saldo dibanding pergerakan. Seluruh tes dijalankan di SQLite, MySQL, dan MariaDB |
| Lintas modul | `tests/Feature/Integration`: satu bulan proyek melewati semua modul dengan peran yang berbeda, dibandingkan dengan hitungan tangan. Termasuk pembatalan seluruhnya, modul yang dimatikan, proyek yang sudah selesai, dan akses setiap peran ke setiap halaman dan lampiran |
| Banyak orang bersamaan | Belasan proses mencatat stok, permintaan, laporan, absensi, lembur, kasbon, dan upah pada saat yang sama di MySQL dan MariaDB. Dijalankan terpisah sebelum tahap dikirim, karena tes otomatis hanya memakai satu koneksi |
| Data pribadi | NIK dan KTP tidak terbaca di database, berkas, riwayat, dan halaman, sampai dibuka oleh orang yang berhak |
| Kebocoran harga | Setiap PDF eksternal dibuat dari data contoh, lalu teksnya diperiksa tidak memuat biaya, upah, vendor, atau margin |
| Kesamaan volume | Volume pada versi internal dan eksternal harus sama persis |
| Akses | Semua rute kecuali login menolak pengunjung yang belum masuk. Setiap formulir menolak gudang, pekerja, alat, dan permintaan milik proyek lain |
| Kegagalan | Alamat rusak, berkas yang tersimpan sebagian, dan halaman galat. Sinyal putus, klik ganda, sesi berakhir, database mati, dan disk penuh dicoba di Chromium sebelum tahap dikirim |
| Ukuran laporan | Setiap laporan menghitung semua baris yang akan ditulisnya, supaya batas 10.000 baris Excel berlaku |
| Batas modul | Deptrac pada setiap perubahan |
| Kecocokan hosting | Tidak ada fungsi PHP yang diblokir Rumahweb di kode aplikasi |
| Cadangan | Data yang dipulihkan sama persis, dan cadangan rusak ditolak sebelum ada yang dihapus |

## 15. Rencana pengembangan

Setiap tahap menghasilkan sesuatu yang bisa dicoba.

| Tahap | Isi | Selesai bila |
|---|---|---|
| 2a | Login, peran, proyek, registry modul, design system | Admin dapat membuat proyek dan mengatur akses |
| 2b | Dokumen, audit, pengaturan, persetujuan, penomoran, katalog | Dokumen contoh dapat diajukan dan disetujui |
| 2c | Uji pasang di Rumahweb | Aplikasi, cron, PDF, unggah, dan pemulihan backup terbukti jalan di hosting |
| 3a | Pricing, Reporting dua versi, Procurement, Inventory, Material | Permintaan sampai Buku Material berjalan utuh, dan PDF kedua versi terbit |
| 3b | Workforce | Absensi sampai slip upah mingguan berjalan utuh |
| 3c | Equipment | Siklus hidup alat berjalan utuh |
| 3d | Rekap biaya proyek, lalu Logistics | Order angkutan sampai pembayaran, dan rekap gabungan terbit dalam dua versi |
| 4 dan 5 | Integrasi dan QA | Lihat bagian 14 |

Uji pasang sengaja ditempatkan di tahap 2c. Masalah hosting lebih murah
ditemukan sebelum modul besar dibangun.
