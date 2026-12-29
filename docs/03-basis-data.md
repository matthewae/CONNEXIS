# Phase 1: Basis data

ERD menampilkan kolom yang penting saja. Semua tabel memiliki `id`, `created_at`,
dan `updated_at`, kecuali disebutkan lain.

## 1. Aturan umum

| Hal | Aturan |
|---|---|
| Uang | `DECIMAL(18,2)`. Tidak pernah memakai tipe float |
| Volume | `DECIMAL(18,4)` |
| Tarif markup | `DECIMAL(9,4)` |
| Kunci asing | `RESTRICT` untuk transaksi. `CASCADE` hanya untuk baris detail dokumen yang masih draf |
| Master data | Soft delete, atau dinonaktifkan bila sudah dipakai |
| Transaksi final | Tidak pernah dihapus atau diubah. Dikoreksi dengan transaksi pembalik |
| JSON | Hanya untuk nilai pengaturan, salinan alur persetujuan, dan isi audit |
| Perhitungan | Memakai `brick/math`, dibulatkan ke rupiah penuh pada hasil akhir per baris slip |

## 2. Core

```mermaid
erDiagram
    users ||--o{ project_members : "menjadi anggota"
    projects ||--o{ project_members : "memiliki"
    roles ||--o{ project_members : "sebagai"
    project_folders |o--o{ projects : "menyatukan"
    clients ||--o{ projects : "pemberi kerja"
    projects ||--o{ project_modules : "mengaktifkan"
    projects ||--o{ issued_reports : "menerbitkan"
    documents ||--o| issued_reports : "berkas PDF"
    documents ||--o| attachments : "menjadi lampiran"
    modules ||--o{ project_modules : "diaktifkan"
    projects |o--o{ settings : "menimpa"
    roles ||--o{ approval_steps : "menyetujui"
    projects ||--o{ approval_requests : "diajukan di"
    approval_requests ||--o{ approval_actions : "riwayat"
    documents |o--o{ approval_requests : "diajukan"
    projects ||--o{ documents : "menyimpan"
    documents ||--|{ document_versions : "versi"
    users ||--o{ audit_logs : "melakukan"

    users {
        string email UK
        string phone
        boolean is_active
        boolean must_change_password
        datetime last_login_at
    }
    roles {
        string name UK
        string label
        boolean is_company_only "tidak bisa dipakai di satu proyek"
        boolean is_system "tidak bisa dihapus"
    }
    clients {
        string name UK
        string type
        string contact_name
        string phone
        string email
        string address
    }
    project_folders {
        string name UK
    }
    projects {
        bigint id PK
        string code UK "huruf besar, dipakai di alamat halaman"
        string name
        bigint project_folder_id FK "kosong berarti berdiri sendiri"
        bigint client_id FK
        string contract_context "private, government_contract, government_swakelola"
        string contract_number
        string location
        date starts_on
        date ends_on "boleh kosong"
        string status
        bigint created_by FK
    }
    modules {
        string key UK
        boolean is_enabled "tanpa baris berarti aktif"
    }
    project_modules {
        bigint project_id FK
        bigint module_id FK
    }
    project_members {
        bigint project_id FK
        bigint user_id FK
        bigint role_id FK
    }
    settings {
        string key
        bigint project_id FK "kosong berarti berlaku untuk perusahaan"
        json value "kosong berarti kembali mengikuti perusahaan"
        date effective_from
        bigint created_by FK
    }
    number_sequences {
        string code "jenis dokumen"
        string scope "proyek atau perusahaan"
        int year
        int last_number
    }
    approval_steps {
        string document_type
        int position
        bigint role_id FK
    }
    approval_requests {
        string document_type
        string approvable_type
        bigint approvable_id
        string subject_label
        bigint project_id FK
        bigint submitted_by FK
        json steps "salinan urutan peran saat diajukan"
        int current_step
        bigint current_role_id FK
        string status "pending, approved, rejected, withdrawn"
        datetime completed_at
    }
    approval_actions {
        bigint approval_request_id FK
        int step
        string decision
        bigint user_id FK
        string note
    }
    documents {
        bigint project_id FK
        string number UK "nomor register"
        string title
        string category
        string confidentiality "project_team, internal_prices, client_prices, personal_data"
        string reference_number "nomor pada dokumennya"
        date document_date
        string status "draft, pending, approved, rejected, voided, attached, issued"
        bigint created_by FK
    }
    attachments {
        bigint document_id FK, UK
        string attachable_type "misalnya purchase_order"
        bigint attachable_id
        string kind "bon, faktur pajak, surat jalan, foto, dan lainnya"
    }
    issued_reports {
        string number UK
        bigint project_id FK
        string report "buku-material, pemakaian-material"
        bigint document_id FK, UK
        date period_start
        date period_end
        bigint item_category_id FK "saringan yang dipakai"
        string search "saringan yang dipakai"
        bigint replaces_id FK, UK "revisi dari"
        bigint issued_by FK
        datetime issued_at
    }
    document_versions {
        bigint document_id FK
        int version
        string path
        string original_name
        string mime_type
        bigint size
        string checksum
        string note
        bigint uploaded_by FK
        timestamp backed_up_at "sudah disalin ke luar hosting"
    }
    system_tasks {
        string name UK
        timestamp succeeded_at
        timestamp failed_at
        string message
    }
    audit_logs {
        bigint user_id FK
        bigint project_id FK
        string action
        string subject_type
        bigint subject_id
        string subject_label
        json before
        json after
        string note
        string visible_with "izin tambahan untuk membacanya"
        string ip_address
    }
```

Tabel `roles`, `permissions`, dan relasinya berasal dari paket Spatie, ditambah
kolom di atas pada `roles`. Peran tingkat perusahaan disimpan di `model_has_roles`,
sedangkan peran di satu proyek disimpan di `project_members`. Seorang karyawan boleh
memegang beberapa peran di proyek yang sama.

Semua tabel di bagian ini sudah dibuat. Tabel `notifications` memakai bentuk bawaan Laravel.

Catatan rancangan:

- **Tanggal berlaku.** `settings`, `item_prices`, dan `pricing_rules` hanya menyimpan
  tanggal mulai. Nilai yang dipakai adalah yang terakhir mulai pada atau sebelum
  tanggal transaksi, jadi masa berlaku tidak mungkin bertumpuk atau berlubang.
- **Urutan penyetuju** berlaku untuk seluruh perusahaan per jenis dokumen. Tanpa baris
  di `approval_steps`, urutan awal dari kode yang dipakai. Batas nilai dan urutan
  khusus proyek ditambahkan bila dibutuhkan (pertanyaan 12).
- **Lampiran milik modul**, misalnya bon dari sebuah PO, disimpan sebagai dokumen biasa
  dan dihubungkan lewat `attachments`. Kolom `attachable_type` berisi nama singkat dari
  modulnya, sehingga Core tidak perlu mengenal modul.
- **`issued_reports` hanya berisi versi eksternal.** Satu PDF hanya bisa direvisi satu
  kali. Koreksi berikutnya merevisi revisinya, jadi urutannya selalu satu garis.
- **`audit_logs` tidak bisa diubah atau dihapus** lewat aplikasi. Model menolaknya.
- **`system_tasks`** hanya menyimpan hasil terakhir cron, cadangan, dan email uji, satu baris
  per tugas. Halaman Server memakainya untuk mengetahui apa yang berhenti.

## 3. Catalog dan Pricing

```mermaid
erDiagram
    item_categories ||--o{ items : "mengelompokkan"
    units ||--o{ items : "satuan dasar"
    items ||--o{ item_unit_conversions : "satuan beli"
    items ||--o{ item_prices : "harga acuan internal"
    vendors |o--o{ item_prices : "menawarkan"
    projects |o--o{ pricing_rules : "khusus proyek"
    projects ||--o{ cost_entries : "biaya internal"
    projects ||--o{ charge_entries : "harga klien"
    items |o--o{ cost_entries : "barang"
    cost_entries |o--o{ cost_entries : "mengurangi"
    cost_entries ||--o{ charge_calculations : "dasar hitung"
    charge_entries ||--|| charge_calculations : "hasil hitung"
    pricing_rules |o--o{ charge_calculations : "dipakai"

    items {
        string code UK
        string name
        string tracking "quantity, unit"
        bigint item_category_id FK
        bigint unit_id FK
        text specification
        boolean is_active
    }
    item_categories {
        string name UK
        string kind "main_material, supporting_material, equipment"
    }
    units {
        string symbol UK
        string name
    }
    vendors {
        string name UK
        string type "supplier, equipment_rental, transport, other"
        string contact_name
        string phone
        string tax_number
        boolean is_active
    }
    item_unit_conversions {
        bigint item_id FK
        bigint unit_id FK
        decimal factor "1 satuan beli = sekian satuan dasar"
    }
    item_prices {
        bigint item_id FK
        bigint project_id FK
        bigint vendor_id FK
        decimal price
        date effective_from
        bigint created_by FK
    }
    pricing_rules {
        bigint project_id FK
        string module
        bigint item_category_id FK
        bigint item_id FK
        string method "percentage, fixed_markup, fixed_price"
        decimal value "kosong berarti kembali ke aturan yang lebih umum"
        date effective_from
        bigint created_by FK
    }
    cost_entries {
        bigint project_id FK
        string module
        string source_type
        bigint source_id
        bigint item_id FK
        string description
        date occurred_on
        decimal quantity
        decimal unit_cost
        decimal total_cost
        boolean is_chargeable "ditagihkan ke klien atau tidak"
        bigint reverses_id FK
        bigint created_by FK
    }
    charge_entries {
        bigint project_id FK
        string module
        bigint item_id FK
        string description
        date occurred_on
        decimal quantity
        decimal unit_price
        decimal total_price
        timestamp replaced_at "diganti hasil hitung ulang"
    }
    charge_calculations {
        bigint cost_entry_id FK
        bigint charge_entry_id FK, UK
        bigint pricing_rule_id FK
        string applied_method
        decimal applied_value
        bigint created_by FK
    }
```

**Biaya internal dan harga klien berada di tabel yang berbeda dengan sengaja.**
PDF versi eksternal hanya membaca `charge_entries`, yang tidak memuat biaya,
persentase markup, maupun rujukan ke keduanya. Hubungan antara biaya dan harga
disimpan di `charge_calculations`, yang hanya dibaca laporan internal. Kebocoran
margin dicegah oleh struktur data, bukan hanya disembunyikan di templat.

Aturan harga yang paling spesifik menang, dengan urutan tetap: proyek + barang,
proyek + kategori, proyek + modul, perusahaan + barang, perusahaan + kategori,
perusahaan + modul. Setiap aturan hanya mengisi satu dari `module`,
`item_category_id`, atau `item_id`. Upah dan angkutan memakai aturan modulnya, karena belum ada
kebutuhan margin yang berbeda per jabatan atau per jenis angkutan.

Ketiga tabel ini hanya bisa ditambah:

- Barang yang kembali dan pembatalan ditulis sebagai baris negatif. Kolom `reverses_id` tidak
  unik, karena satu pengeluaran bisa kembali beberapa kali. Harga kliennya mengikuti harga
  saat barang itu keluar, bukan margin hari ini.
- Susut, kelebihan hitung, dan sejenisnya adalah biaya dengan `is_chargeable = false`,
  sehingga tidak pernah mendapat harga klien.
- Bila margin diubah dan harga dihitung ulang, baris lama diberi `replaced_at` dan baris
  baru ditambahkan. Laporan hanya membaca baris tanpa `replaced_at`.
- Biaya tanpa margin tidak mendapat baris di `charge_entries`. Harga nol atau harga sama
  dengan biaya akan terlihat seperti sudah selesai.

## 4. Procurement dan Inventory

```mermaid
erDiagram
    requisitions ||--|{ requisition_items : "meminta"
    items ||--o{ requisition_items : "diminta"
    vendors ||--o{ purchase_orders : "menerima pesanan"
    purchase_orders ||--|{ purchase_order_items : "memesan"
    requisition_items ||--o{ purchase_order_items : "dipenuhi bertahap"
    requisition_items ||--o{ requisition_fulfilments : "dipenuhi tanpa pembelian"
    purchase_orders ||--o{ goods_receipts : "diterima bertahap"
    goods_receipts ||--|{ goods_receipt_items : "menerima"
    purchase_order_items ||--o{ goods_receipt_items : "realisasi"
    projects |o--o{ warehouses : "memiliki"
    projects |o--o{ stock_documents : "dibebankan ke"
    warehouses ||--o{ stock_documents : "asal"
    stock_documents ||--|{ stock_document_items : "merinci"
    items ||--o{ stock_movements : "bergerak"
    warehouses ||--o{ stock_movements : "lokasi"
    warehouses ||--o{ stock_balances : "saldo"
    items ||--o{ stock_balances : "saldo"
    stock_movements |o--o| stock_movements : "membalik"

    requisitions {
        string number UK
        bigint project_id FK
        bigint requested_by FK
        string purpose "untuk pekerjaan apa"
        date needed_on
        string status
    }
    requisition_items {
        bigint item_id FK
        bigint unit_id FK
        decimal unit_factor "isi satuan beli saat itu"
        decimal quantity
        decimal approved_quantity
        string status "open, fulfilled, closed"
        text notes
    }
    requisition_fulfilments {
        bigint requisition_item_id FK
        string source_type "sewa, atau serah terima dari gudang"
        bigint source_id
        decimal planned_quantity
        decimal fulfilled_quantity
    }
    purchase_orders {
        string number UK
        string type "order, direct"
        bigint project_id FK
        bigint vendor_id FK
        date ordered_on
        date delivery_on
        decimal subtotal
        decimal discount_total
        string tax_mode "tanpa PPN, belum termasuk, sudah termasuk"
        decimal tax_rate
        string tax_portion "11/12 atau 1/1"
        decimal tax_base
        decimal tax_total
        decimal grand_total
        string status
    }
    purchase_order_items {
        bigint requisition_item_id FK "kosong pada beli tunai"
        bigint item_id FK
        bigint unit_id FK
        decimal unit_factor
        decimal quantity
        decimal base_quantity
        decimal received_quantity
        decimal unit_price
        decimal discount_rate
        decimal line_total
    }
    goods_receipts {
        string number UK
        bigint purchase_order_id FK
        bigint project_id FK
        bigint warehouse_id FK
        date received_on
        string delivery_note_number
        string status "draft, final, cancelled"
    }
    goods_receipt_items {
        bigint purchase_order_item_id FK
        bigint item_id FK
        decimal quantity
        decimal base_quantity
        decimal rejected_quantity
        string rejection_reason
        decimal total_cost "terisi saat difinalkan"
    }
    warehouses {
        bigint project_id FK "kosong berarti gudang pusat"
        string name
        boolean is_active
    }
    stock_documents {
        string number UK
        string type "opening, issue, return, adjustment, transfer"
        bigint project_id FK "proyek tempat dokumen dicatat"
        bigint warehouse_id FK
        bigint destination_warehouse_id FK "untuk transfer"
        bigint issue_id FK "untuk return, pengeluaran asalnya"
        string work_area
        string received_by
        date occurred_on
        string reason
        string status
    }
    stock_document_items {
        bigint item_id FK
        bigint unit_id FK
        decimal unit_factor
        decimal quantity
        decimal base_quantity
        decimal expected_quantity "stok saat dihitung fisik"
        decimal unit_cost "untuk saldo awal"
    }
    stock_movements {
        bigint warehouse_id FK
        bigint item_id FK
        bigint project_id FK
        string type
        decimal quantity_in
        decimal quantity_out
        decimal unit_cost
        decimal value
        date occurred_on
        string source_type
        bigint source_id
        string reference_number
        bigint vendor_id FK
        string description
        bigint reverses_id FK, UK
        bigint created_by FK
    }
    stock_balances {
        bigint warehouse_id FK
        bigint item_id FK
        decimal quantity
        decimal value
        decimal minimum_quantity
    }
```

Pembelian tunai di toko dengan bon memakai tabel yang sama dengan
`type = direct`. Pengguna mengisi satu formulir berisi barang, harga, dan foto
bon, lalu sistem mencatat pembelian dan penerimaannya sekaligus.

Harga dan jumlah pada PO memakai satuan beli. Buku stok selalu memakai satuan
dasar, dikonversi saat penerimaan. Isi satuan (`unit_factor`) disalin ke setiap baris,
jadi mengubah katalog tidak mengubah dokumen lama.

Tidak ada tabel untuk utang atau pembayaran ke vendor. Itu memang tidak dicatat.

**Nilai stok** disimpan sebagai jumlah rupiah, bukan sebagai harga rata-rata, supaya
pembulatan tidak menumpuk. Harga rata-rata adalah `value` dibagi `quantity`. Barang terakhir
yang keluar membawa seluruh sisa nilainya, sehingga stok nol selalu bernilai nol.

Cara kerja Buku Material:

1. `stock_movements` hanya bisa ditambah. Tidak ada fitur untuk mengubah atau
   menghapus barisnya, dan tidak ada kolom sisa stok yang bisa diisi pengguna.
2. Sisa stok pada laporan dihitung dengan window function
   (`SUM(...) OVER (PARTITION BY ... ORDER BY occurred_on, id)`), sehingga tetap
   benar ketika ada transaksi bertanggal mundur.
3. `stock_balances` adalah saldo siap pakai. Barisnya dikunci
   (`SELECT ... FOR UPDATE`) setiap kali barang bergerak, sehingga dua petugas tidak bisa
   mengeluarkan stok yang sama. Aturan menguncinya ada di
   [arsitektur bagian 8](02-arsitektur.md#banyak-orang-menyimpan-bersamaan).
4. Pengeluaran ditolak bila membuat saldo negatif, termasuk saldo pada tanggal
   setelah transaksi bertanggal mundur.
5. Setiap malam sistem membandingkan `stock_balances` dengan jumlah pergerakan
   dan memberi tahu admin bila ada selisih.

## 5. Workforce

Seluruh tabel di bawah sudah dibuat.

```mermaid
erDiagram
    positions ||--o{ workers : "jabatan"
    workers ||--o| worker_identities : "data pribadi"
    workers ||--o{ personal_files : "KTP dan berkas lain"
    workers ||--o{ worker_rates : "tarif harian"
    workers ||--o{ project_workers : "bekerja di"
    projects ||--o{ project_workers : "pekerja proyek"
    projects ||--o{ attendance_sheets : "satu lembar per hari"
    attendance_sheets ||--o{ attendances : "berisi"
    workers ||--o{ attendances : "hadir"
    attendance_corrections ||--|{ attendance_correction_lines : "perubahan"
    workers ||--o{ attendance_correction_lines : "dikoreksi"
    overtime_assignments ||--|{ overtime_candidates : "calon"
    workers ||--o{ overtime_candidates : "diundi atau dipilih"
    overtime_candidates |o--o| overtime_candidates : "digantikan"
    workers ||--o{ cash_advances : "kasbon"
    projects ||--o{ payroll_periods : "upah mingguan"
    payroll_periods ||--o{ payroll_adjustments : "penyesuaian"
    payroll_periods ||--o{ payslips : "slip"
    workers ||--o{ payslips : "menerima"
    payslips ||--|{ payslip_lines : "rincian"
    payslips |o--o{ attendances : "membayar"
    payslips |o--o{ overtime_candidates : "membayar"
    cash_advances ||--o{ cash_advance_repayments : "dikembalikan"
    payslips |o--o{ cash_advance_repayments : "memotong"

    workers {
        string code UK "PK-0001"
        string name
        string class "internal, external"
        bigint position_id FK
        string phone
        string notes
        boolean is_active
        bigint created_by FK
    }
    worker_identities {
        bigint worker_id FK, UK
        text identity_number "NIK, terenkripsi"
        char identity_hash UK "HMAC, mencegah NIK ganda"
        text address "terenkripsi"
    }
    personal_files {
        string owner_type
        bigint owner_id
        string kind "KTP, KK, sertifikat, dan lain-lain"
        string path "isinya terenkripsi"
        char checksum
        bigint uploaded_by FK
        datetime backed_up_at
    }
    worker_rates {
        bigint worker_id FK
        bigint project_id FK "kosong berarti semua proyek"
        decimal daily_rate
        date effective_from
        bigint created_by FK
    }
    project_workers {
        bigint project_id FK
        bigint worker_id FK
        date joined_on
        date left_on "hari terakhir"
    }
    attendance_sheets {
        bigint project_id FK
        date work_date
        bigint recorded_by FK "penyimpan terakhir"
    }
    attendances {
        bigint attendance_sheet_id FK
        bigint project_id FK
        bigint worker_id FK
        date work_date
        string worker_class "pada hari itu"
        bigint position_id FK "pada hari itu"
        string status "present, half_day, leave, sick, absent"
        decimal day_fraction "1, 0.5, atau 0"
        char checked_in_at "07:00"
        char checked_out_at
        string note
        bigint payslip_id FK "slip yang membayarnya"
    }
    attendance_corrections {
        bigint project_id FK
        date work_date
        string reason
        string status "pending, approved, rejected, withdrawn"
        bigint requested_by FK
    }
    attendance_correction_lines {
        bigint attendance_correction_id FK
        bigint worker_id FK
        json before
        json after
    }
    overtime_assignments {
        string number UK "SPKL"
        bigint project_id FK
        date work_date
        string purpose
        char planned_end
        string method "random, manual"
        int requested_count
        bigint draw_seed "nomor undian"
        int lookback_days
        string status "draft, pending, rejected, approved, completed, cancelled"
        bigint created_by FK
    }
    overtime_candidates {
        bigint overtime_assignment_id FK
        bigint worker_id FK
        string worker_class "salinan"
        char starts_at
        int recent_count
        int draw_number
        int draw_rank
        string status "reserve, selected, accepted, declined"
        string note
        bigint replaced_by_id FK
        datetime responded_at
        char ended_at
        int minutes
        bigint payslip_id FK "slip yang membayarnya"
    }
    holidays {
        date holiday_on UK
        string name
        bigint created_by FK
    }
    cash_advances {
        string number UK "KSB"
        bigint project_id FK
        bigint worker_id FK
        decimal amount
        string purpose
        date requested_on
        date pay_on "Rabu berikutnya"
        string status "draft, pending, rejected, approved, paid, cancelled"
        date paid_on
        bigint paid_by FK
        bigint created_by FK
    }
    payroll_periods {
        string number UK "UPH"
        bigint project_id FK
        date starts_on
        date ends_on
        date pay_on
        string status "draft, pending, rejected, approved, cancelled"
        bigint created_by FK
    }
    payroll_adjustments {
        bigint payroll_period_id FK
        bigint worker_id FK
        string kind "addition, overpayment, deduction, cash_advance"
        decimal amount
        string note
        bigint created_by FK
    }
    payslips {
        bigint payroll_period_id FK
        bigint worker_id FK
        decimal attendance_earnings
        decimal overtime_earnings
        decimal other_earnings
        decimal other_deductions
        decimal cash_advance_cap "persen yang berlaku"
        decimal cash_advance_before "kasbon sebelum dipotong"
        decimal cash_advance_deduction
        decimal net_pay
        date paid_on
        bigint paid_by FK
    }
    payslip_lines {
        bigint payslip_id FK
        string kind "attendance, holiday, leave, overtime, addition, overpayment, deduction"
        bigint position_id FK
        string description
        decimal quantity "hari atau jam"
        decimal rate
        decimal multiplier "1.5, 2, 3, 4"
        decimal amount
    }
    cash_advance_repayments {
        bigint cash_advance_id FK
        bigint payslip_id FK "kosong bila dikembalikan tunai"
        decimal amount
        date repaid_on
        string note
        datetime cancelled_at
        bigint created_by FK
    }
```

Pekerja dan absensi:

- **Golongan** hanya dua, yaitu Internal dan Eksternal, dan kode bergantung padanya. Karena itu
  golongan disimpan sebagai pilihan tetap, bukan tabel. Jam kerjanya ada di `settings`, per
  perusahaan atau proyek dan bertanggal, jadi tidak ada tabel jadwal.
- **Tarif** hanya memiliki tanggal mulai. Yang berlaku adalah baris terbaru pada tanggal itu, dan
  tarif khusus proyek menang atas tarif umum. Tarif yang sudah berlaku tidak bisa dihapus.
- **`project_workers`** menentukan siapa yang muncul di absensi pada tanggal tertentu. Pekerja
  yang keluar tetap tampil pada hari-hari yang sudah tercatat.
- **Golongan dan jabatan disalin** ke setiap baris absensi, sehingga rekap lama tidak berubah saat
  seseorang naik jabatan.
- **`attendance_sheets`** mewakili absensi satu proyek pada satu hari. Foto, surat, dan
  riwayatnya menempel di sini.
- **Koreksi** menyimpan isi sebelum dan sesudah. Bila absensinya sudah berubah saat disetujui,
  persetujuannya ditolak sistem supaya tidak menimpa catatan yang lebih baru.
- **NIK** dicocokkan lewat HMAC dengan kunci aplikasi. Hash biasa bisa ditebak dengan mencoba semua
  kemungkinan 16 angka.

Lembur:

- **`overtime_candidates`** memuat semua yang ikut undian, bukan hanya yang terpilih. Bersama
  `draw_seed` dan `recent_count`, hasilnya bisa diundi ulang dan harus sama. Halaman lembur
  melakukannya setiap kali dibuka, sehingga perubahan langsung di database terlihat.
- **`starts_at`** adalah jam pulang golongannya saat lembur dibuat. Jam kerja yang diubah kemudian
  tidak menggeser lembur lama.
- **`minutes`** baru terisi setelah lembur selesai. Kosong berarti belum dicatat, nol berarti tidak
  jadi lembur. Hanya kolom ini yang akan masuk hitungan upah.
- Seseorang paling banyak ikut satu lembur per tanggal di semua proyek. Aturan ini dijaga dengan
  mengunci baris pekerjanya, karena lembur yang dibatalkan tetap tersimpan.
- Lembur melewati tengah malam belum didukung.

Kasbon dan upah:

- **Upah dihitung per proyek.** Satu `payroll_periods` adalah upah satu proyek dalam satu minggu.
  Rancangan awal memakai satu slip perusahaan per pekerja, tetapi penyetuju, izin, dan biaya semuanya
  per proyek. Orang yang bekerja di dua proyek menerima dua slip. Batas potongan dihitung dari
  setiap slip, sehingga jumlahnya sama dengan batas dari seluruh upahnya.
- **Slip baru disimpan saat diajukan.** Sebelum itu halamannya menghitung langsung dari absensi,
  lembur, kasbon, dan penyesuaian. Bila ditarik atau ditolak, slip usulannya dihapus dan dihitung lagi.
  Slip yang sudah disetujui tidak pernah dihapus.
- **`payslip_lines`** menyimpan jumlah, tarif, dan kelipatan yang dipakai. Perubahan tarif atau
  pengaturan sesudahnya tidak mengubah slip lama.
- **`holidays`** berlaku untuk semua proyek dan diisi per tanggal, karena tanggalnya ditetapkan
  pemerintah setiap tahun.
- **`pay_on`** pada kasbon adalah hari bayar yang dijadwalkan, dan `paid_on` tanggal uangnya diberikan.

Pencegahan bayar ganda dan potong ganda:

- `attendances` unik per pekerja, proyek, dan tanggal. Total `day_fraction`
  seorang pekerja di semua proyek tidak boleh lebih dari 1 per hari.
- Absensi dan lembur yang sudah masuk slip menunjuk ke slip itu lewat `payslip_id`. Yang sudah
  menunjuk ke sebuah slip tidak ikut dihitung lagi dan tidak bisa diubah.
- Periode sebuah proyek tidak boleh bertumpuk, kecuali dengan periode yang dibatalkan. Baris proyeknya
  dikunci saat periode dibuat.
- `cash_advance_repayments` unik per kasbon dan slip. Sisa kasbon dihitung dari
  nilai kasbon dikurangi seluruh pengembalian yang sah, bukan disimpan sebagai angka
  yang bisa diubah. Pengembalian yang salah dibatalkan dengan `cancelled_at`, bukan dihapus.

## 6. Equipment

```mermaid
erDiagram
    items ||--o{ equipment_units : "wujud fisik"
    projects |o--o{ equipment_units : "lokasi sekarang"
    goods_receipt_items |o--o{ equipment_units : "dibeli"
    equipment_rental_items |o--o{ equipment_units : "disewa"
    vendors ||--o{ equipment_rentals : "menyewakan"
    projects ||--o{ equipment_rentals : "memesan"
    equipment_rentals ||--|{ equipment_rental_items : "merinci"
    requisition_items |o--o{ equipment_rental_items : "diminta"
    equipment_rentals ||--o{ equipment_rental_charges : "biaya"
    equipment_movements ||--|{ equipment_movement_items : "merinci"
    equipment_units ||--o{ equipment_movement_items : "riwayat"
    equipment_units ||--o{ equipment_stays : "berada di proyek"
    projects ||--o{ equipment_stays : "ditempati"
    equipment_units ||--o{ equipment_usages : "dipakai"
    projects ||--o{ equipment_usages : "di proyek"
    items ||--o{ equipment_rates : "tarif internal"

    equipment_units {
        string code UK "UNIT-0001"
        bigint item_id FK
        string ownership "owned, rented"
        bigint goods_receipt_item_id FK "bila dibeli lewat aplikasi"
        bigint equipment_rental_item_id FK "bila sewa"
        string serial_number
        decimal acquisition_cost
        bigint project_id FK "kosong berarti gudang perusahaan"
        string status "available, in_use, in_repair, lost, disposed, returned, cancelled"
        string condition "good, light_damage, heavy_damage"
        string holder_name "pemakai sekarang"
        date due_on "janji kembali"
    }
    equipment_movements {
        string number UK
        string type "register, transfer, issue, return, repair, repaired, lost, found, return_to_vendor, dispose"
        bigint project_id FK "proyek tempat dicatat"
        bigint from_project_id FK
        bigint to_project_id FK
        date moved_on
        string handed_by
        string received_by
        datetime cancelled_at
        string cancel_reason
    }
    equipment_movement_items {
        bigint equipment_movement_id FK
        bigint equipment_unit_id FK
        string status_before
        string condition_before
        string holder_before
        string condition_after
    }
    equipment_stays {
        bigint equipment_unit_id FK
        bigint project_id FK
        date starts_on
        date ends_on "kosong selama masih di sana"
    }
    equipment_usages {
        bigint equipment_unit_id FK
        bigint project_id FK
        date used_on
        string state "used, half_day, idle, broken"
        decimal hours
        decimal rate "salinan tarif hari itu"
        string rate_basis
        decimal cost "kosong bila belum ada tarif, atau alat sewa"
    }
    equipment_rates {
        bigint item_id FK
        bigint project_id FK "kosong berarti semua proyek"
        decimal rate
        string rate_basis "hour, day"
        date effective_from
    }
    equipment_rentals {
        string number UK
        bigint project_id FK
        bigint vendor_id FK
        date starts_on
        date ends_on
        decimal mobilization_cost
        string tax_mode
        decimal grand_total "perkiraan yang disetujui"
        string status "draft, pending, rejected, approved, running, closed, cancelled"
    }
    equipment_rental_items {
        bigint item_id FK
        bigint requisition_item_id FK
        int quantity
        decimal duration
        decimal rate
        string rate_basis "hour, day, week, month"
        date charged_until
    }
    equipment_rental_charges {
        bigint equipment_rental_id FK
        bigint equipment_rental_item_id FK "kosong untuk mobilisasi"
        date starts_on
        date ends_on
        decimal quantity
        decimal proposed_quantity "hitungan aplikasi"
        decimal amount
        decimal cost "yang masuk biaya proyek"
        datetime cancelled_at
    }
```

Empat jenis alat pada spesifikasi sebenarnya dua hal yang berbeda, sehingga
disimpan sebagai dua sifat:

| | Milik sendiri | Sewa |
|---|---|---|
| **Habis pakai** (`tracking = quantity`) | Masuk buku stok | Belum bisa dicatat |
| **Dipakai ulang** (`tracking = unit`) | Satu catatan per unit, dengan riwayat | Satu catatan per unit, dengan masa sewa |

- **Status hanya berubah lewat serah terima.** Status, kondisi, pemakai, dan lokasi di
  `equipment_units` adalah hasil dari `equipment_movements` terakhir. Keadaan sebelumnya ikut
  disimpan, sehingga catatan terakhir yang salah bisa dibatalkan dan unitnya kembali seperti semula.
- **Lokasi per tanggal** ada di `equipment_stays`. Dari situ dihitung hari sewa, hari menganggur, dan
  siapa saja yang muncul di isian pemakaian pada tanggal yang lampau.
- **Pemakaian unik** per unit, proyek, dan tanggal. Di dua proyek pada hari yang sama, jumlahnya
  paling banyak satu hari.
- **Biaya menyimpan salinan tarifnya.** Tarif yang diubah belakangan tidak mengubah hari yang sudah
  dibiayai. Hari yang belum punya tarif dihitung saat tarifnya dicatat.
- **Biaya sewa** dicatat per periode yang bersambung, dan `charged_until` mencegah hari yang sama
  dibiayai dua kali. Yang dibatalkan hanya periode terakhir, dengan pembalik di `cost_entries`.
- Transaksi alat mengunci unit lebih dulu, lalu sewanya, urut `id` (`UnitLock`).

## 7. Logistics

```mermaid
erDiagram
    transport_types ||--o{ transport_orders : "jenis"
    vendors |o--o{ transport_orders : "pelaksana"
    transport_orders ||--|{ transport_lines : "rincian"
    units ||--o{ transport_lines : "dasar hitung"
    transport_orders ||--o{ transport_payments : "dibayar"

    transport_types {
        string name UK
        boolean is_active
    }
    transport_orders {
        string number UK
        bigint project_id FK
        bigint transport_type_id FK
        bigint vendor_id FK "kosong untuk kendaraan sendiri"
        string origin
        string destination
        date transported_on "rencana"
        string vehicle_number
        string responsible_name
        string purchase_order_reference "teks bebas, opsional"
        string status "requested, draft, pending, rejected, approved, completed, cancelled"
        decimal estimated_total "yang disetujui"
        date completed_on "tanggal biaya proyek"
        decimal actual_total
    }
    transport_lines {
        string description
        bigint unit_id FK
        decimal planned_quantity
        decimal actual_quantity "kosong sampai diangkut"
        decimal rate "kosong pada permintaan"
        decimal total
    }
    transport_payments {
        date paid_on
        decimal amount "negatif untuk uang kembali"
        string method "transfer, cash"
        datetime cancelled_at
        string cancel_reason
    }
```

Per rit, per volume, per jumlah, dan per unit semuanya adalah volume dikali tarif
dengan satuan berbeda. Karena itu dasar hitung cukup diambil dari tabel `units`,
dan satuan baru dapat ditambah tanpa mengubah kode. Satu order boleh memuat beberapa
muatan dengan satuan yang berbeda.

- **Biaya mengikuti volume aktual.** `estimated_total` adalah nilai yang disetujui. Biaya proyek baru
  ditulis saat `actual_quantity` diisi, dengan `transport_orders` sebagai sumbernya.
- **Catatan volume yang salah dibatalkan, bukan ditimpa.** Biayanya dibalik di `cost_entries`, lalu
  ordernya kembali ke `approved`. Angka lamanya tetap ada di riwayat.
- **Sisa pembayaran selalu dihitung** dari `transport_payments` yang tidak dibatalkan, tidak disimpan
  sebagai kolom. Uang kembali adalah baris negatif.
- Semua perubahan pada satu order mengunci barisnya lebih dulu, jadi dua orang tidak bisa membayar
  bagian yang sama.
- Logistics tidak punya hubungan ke tabel Procurement. Nomor PO di order hanya teks untuk dibaca.

## 8. Indeks utama

| Tabel | Indeks |
|---|---|
| `stock_movements` | (`warehouse_id`, `item_id`, `occurred_on`, `id`) |
| `stock_movements`, `cost_entries` | (`source_type`, `source_id`) |
| `attendances` | unik (`worker_id`, `project_id`, `work_date`), dan (`project_id`, `work_date`) |
| `cash_advances` | (`project_id`, `status`), (`worker_id`, `status`) |
| `payroll_periods` | (`project_id`, `starts_on`) |
| `payslips` | unik (`payroll_period_id`, `worker_id`) |
| `cost_entries`, `charge_entries` | (`project_id`, `occurred_on`) |
| `equipment_units` | (`project_id`, `status`), (`item_id`, `status`) |
| `equipment_usages` | unik (`equipment_unit_id`, `project_id`, `used_on`), dan (`project_id`, `used_on`) |
| `equipment_rentals` | (`project_id`, `status`), (`status`, `ends_on`) |
| `transport_orders` | (`project_id`, `status`), (`project_id`, `completed_on`) |
| `transport_payments` | (`transport_order_id`, `paid_on`) |
| `documents` | (`project_id`, `status`) |
| `approval_requests` | (`status`, `current_role_id`), (`approvable_type`, `approvable_id`) |
| `audit_logs` | (`subject_type`, `subject_id`), (`project_id`, `created_at`) |
| `settings` | (`key`, `project_id`, `effective_from`) |
