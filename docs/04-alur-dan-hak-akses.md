# Phase 1: Alur bisnis dan hak akses

## 1. Cara kerja hak akses

CONNEXIS hanya untuk karyawan perusahaan. Akun dibuat oleh admin, tidak ada
pendaftaran mandiri, dan semua halaman membutuhkan login. Klien, vendor, dan pihak
luar lain tidak memiliki akun. Akun karyawan yang keluar dinonaktifkan, bukan
dihapus, supaya riwayatnya tetap utuh.

Seorang pengguna boleh melakukan sesuatu bila salah satu ini terpenuhi:

1. Peran **tingkat perusahaan** miliknya memiliki izin itu. Berlaku di semua proyek.
2. Peran miliknya **di proyek tersebut** memiliki izin itu.

Aturan yang tidak bisa dilanggar lewat pengaturan:

- Pengaju tidak bisa menyetujui pengajuannya sendiri, termasuk Super Administrator.
- Membuka NIK, alamat, dan KTP membutuhkan izin khusus, dan setiap akses tercatat.

- Akun Super Administrator hanya bisa diubah oleh Super Administrator lain.
- Tidak ada yang bisa mengubah peran atau menonaktifkan akunnya sendiri.
- Manajer proyek tidak bisa mengubah perannya sendiri di proyek itu.

Setelah proyek selesai atau dibatalkan, semua modul menolak pekerjaan baru: permintaan, PO, barang
keluar, absensi, lembur, kasbon, sewa, pemakaian alat, dan angkutan. Yang masih berjalan tetap bisa
diselesaikan, misalnya menerima barang yang sudah dipesan, memindahkan sisa stok, membayar upah,
mengembalikan alat, dan mencetak laporan.

Akun baru mendapat kata sandi sementara yang hanya tampil sekali dan wajib diganti
saat pertama masuk.

Izin setiap peran hanya bisa diubah oleh Super Administrator. Administrator
Perusahaan membuat akun dan memberikan peran, kecuali peran Super Administrator.
Tabel di bawah adalah nilai awal.

## 2. Matriks peran

**L** lihat, **K** kelola (buat, ubah, batalkan), **S** setujui atau tolak,
**E** ekspor dan cetak. Tanda strip berarti tanpa akses.

| Peran | Proyek | Permintaan | PO | Penerimaan dan stok | Pekerja dan absensi | Lembur | Kasbon dan upah | Alat | Sewa alat | Logistik |
|---|---|---|---|---|---|---|---|---|---|---|
| Super Administrator | LKSE | LKSE | LKSE | LKSE | LKSE | LKSE | LKSE | LKSE | LKSE | LKSE |
| Administrator Perusahaan | LKE | LKE | LKE | LE | LKE | LE | LE | LE | LKE | LE |
| Manajer Proyek | LKE | LKSE | LSE | LSE | LSE | LSE | LSE | LSE | LSE | LSE |
| Pengawas Lapangan | L | LK | - | L | LK | LK | L | LK | - | LK |
| Petugas Pengadaan | L | LKE | LKE | L | - | - | - | L | LKE | L |
| Petugas Gudang | L | LK | L | LKE | - | - | - | L | - | L |
| Admin Tenaga Kerja | L | - | - | - | LKE | LKE | LKE | - | - | - |
| Petugas Keuangan | L | LE | LSE | LE | LE | LE | LSE | LE | LSE | LSE |
| Petugas Alat | L | LK | L | L | - | - | - | LKE | L, tanpa harga | L |
| Petugas Logistik | L | L | - | L | - | - | - | L | - | LKE |

| Peran | Harga internal | Harga klien | Atur harga | PDF internal | PDF eksternal | Data pribadi pekerja | Pengaturan |
|---|---|---|---|---|---|---|---|
| Super Administrator | Ya | Ya | Ya | Ya | Ya | Ya | Ya |
| Administrator Perusahaan | Ya | Ya | Ya | Ya | Ya | Ya | Ya |
| Manajer Proyek | Ya | Ya | - | Ya | Ya | - | Proyeknya |
| Petugas Keuangan | Ya | Ya | Ya | Ya | Ya | - | - |
| Petugas Pengadaan | Ya | - | - | Bidangnya | - | - | - |
| Admin Tenaga Kerja | Upah saja | - | - | Bidangnya | - | Ya | - |
| Petugas Logistik | Tarif angkutan saja | - | - | Bidangnya | - | - | - |
| Petugas Gudang, Petugas Alat | - | - | - | Bidangnya, tanpa harga | - | - | - |
| Pengawas Lapangan | Upah di proyeknya saja | - | - | - | - | - | - |

Rekap biaya proyek versi internal memuat jumlah upah setiap jabatan, jadi izinnya terpisah: *Rekap
biaya proyek, termasuk jumlah upah*. Secara bawaan izin itu dimiliki Administrator Perusahaan, Manajer
Proyek, dan Keuangan. Pembacanya juga harus boleh melihat harga internal dan harga klien. Rekap biaya
folder memakai syarat yang sama untuk setiap proyek di dalamnya.

Alat di gudang perusahaan bisa dilihat semua orang yang mengurus alat, tetapi hanya peran tingkat
perusahaan yang bisa mengirimkannya. Menghapus alat dari daftar memerlukan izin menyetujui alat.
Biaya sewa dicatat oleh Pengadaan, atau oleh penyetuju sewanya.

Folder proyek diatur oleh peran tingkat perusahaan yang boleh mengelola proyek. Karyawan lain hanya
melihat folder yang berisi proyeknya, dan jumlah di folder itu hanya menghitung proyek yang boleh
ia buka.

Pengawas Lapangan tidak bisa mengekspor laporan. Pengecualiannya dua lembar yang tidak memuat uang: surat
perintah kerja lembur, karena ia yang mengumpulkan tanda tangan, dan order angkutan untuk sopir.

Tarif dan pembayaran angkutan punya izin sendiri, *Tarif dan pembayaran angkutan*. Dengan izin itu
Petugas Logistik mengurus tarif angkutan tanpa bisa melihat harga material, upah, atau margin. Yang
memilikinya secara bawaan: Administrator Perusahaan, Manajer Proyek, Keuangan, dan Petugas Logistik.

Peran tanpa izin harga internal tetap bisa bekerja dengan dokumen terkait, tetapi
kolom harga tidak dikirim ke layarnya. Contohnya, Petugas Gudang melihat barang dan
jumlah pada PO saat menerima barang, tanpa harganya. Foto bon dan faktur yang sudah
tersimpan hanya bisa dibuka oleh peran dengan izin harga internal, dan oleh pengunggahnya
sendiri.

PDF eksternal hanya bisa diterbitkan oleh peran dengan izin *PDF versi eksternal untuk
klien*. Bila laporannya memuat harga, peran itu juga harus boleh melihat harga klien. Setiap
penerbitan tercatat di arsip.

| Peran | Dokumen proyek | Katalog dan vendor | Pemberi kerja | Pengguna | Riwayat perubahan |
|---|---|---|---|---|---|
| Super Administrator | LKS | LK | LK | LK | L |
| Administrator Perusahaan | LK | LK | LK | LK | L |
| Manajer Proyek | LKS | L | L | - | L, proyeknya |
| Petugas Keuangan | LK | L | L | - | - |
| Petugas Pengadaan | LK | LK | - | - | - |
| Peran lainnya | LK | L | - | - | - |

Halaman Server dan unduhan cadangan hanya untuk Super Administrator, karena cadangan memuat
seluruh data termasuk upah dan data pribadi. Izinnya bernama `system.manage`, dan tidak
diberikan ke peran lain secara bawaan.

Katalog dan vendor dipakai semua proyek, jadi hanya bisa dikelola dari peran tingkat
perusahaan. Entri riwayat tentang harga, margin, dan data pribadi hanya tampil untuk
orang yang memiliki izin melihat data itu.

### Dokumen proyek

Setiap dokumen memiliki tingkat akses yang terisi otomatis dari kategorinya.

| Tingkat akses | Kategori yang memakainya sebagai nilai awal | Yang bisa membuka |
|---|---|---|
| Semua anggota proyek | Gambar, surat, berita acara, laporan, foto, lainnya | Semua anggota proyek |
| Harga internal | Bon atau faktur | Peran dengan izin harga internal |
| Harga klien | Kontrak, RAB | Peran dengan izin harga klien |
| Data pribadi, berkasnya terenkripsi | KTP dan data pekerja, tidak bisa diturunkan | Peran dengan izin data pribadi |

Pengunggah selalu bisa membuka berkas yang ia unggah sendiri, tetapi bukan versi baru
yang ditambahkan orang lain. Setiap kali berkas data pribadi dibuka, namanya tercatat.

```mermaid
stateDiagram-v2
    [*] --> Draf: diunggah
    Draf --> Menunggu: diajukan
    Menunggu --> Draf: ditarik pengaju
    Menunggu --> Disetujui: semua tahap menyetujui
    Menunggu --> Ditolak: ditolak dengan alasan
    Ditolak --> Menunggu: diperbaiki dan diajukan lagi
    Disetujui --> Draf: berkas diganti versi baru
    Draf --> Dibatalkan
    Ditolak --> Dibatalkan
    Disetujui --> Dibatalkan: hanya pengelola proyek
```

- Selama menunggu, berkas dan keterangannya tidak bisa diubah.
- Yang boleh mengubah dokumen adalah pengunggahnya dan pengelola proyek.
- Penyetuju harus memegang peran pada tahap itu dan boleh membuka dokumennya. Bila
  tidak ada orang lain yang memenuhi syarat, pengajuan diarahkan ke Super
  Administrator.
- Dokumen tidak pernah dihapus. Dokumen yang batal tetap bisa dibaca beserta alasannya.

## 3. Material: dari permintaan sampai Buku Material

```mermaid
flowchart TD
    A["Permintaan dibuat"] --> B["Diajukan"]
    B --> C{"Persetujuan"}
    C -->|"ditolak"| A
    C -->|"disetujui, jumlah bisa disesuaikan"| D["PO ke vendor, bisa beberapa kali"]
    D --> E["Barang diterima, bisa bertahap"]
    E --> F["Stok masuk otomatis"]
    F --> G["Pemakaian di lapangan"]
    G --> H["Stok keluar otomatis"]
    H --> I["Biaya internal dan harga klien tercatat"]
    F --> J["Buku Material"]
    H --> J
```

**Permintaan dan pembelian**

- Barang dipilih dari katalog. Barang yang belum ada didaftarkan dulu oleh Petugas
  Pengadaan, supaya stoknya tidak terpecah menjadi beberapa nama.
- Permintaan berstatus *Selesai* bila semua barisnya sudah diterima atau ditutup.
- Jumlah pada seluruh PO tidak boleh melebihi jumlah yang disetujui.
- Pembelian tunai di toko dicatat dengan satu formulir berisi barang, harga, dan foto bon.
  Barangnya langsung masuk stok, tanpa PO terpisah. Batas nilainya dapat diatur.
- Barang rusak atau ditolak dicatat saat penerimaan dan tidak menambah stok.
- Bon wajib dilampirkan sebelum penerimaan difinalkan. Faktur pajak, surat jalan,
  foto, dan perhitungan bersifat opsional. Kewajiban ini dapat diatur.
- Utang dan pembayaran ke vendor tidak dicatat.

**Gudang dan stok**

- Barang keluar menjadi biaya proyek saat dipakai, dengan harga rata-rata pada saat
  dicatat. Pengeluaran bertanggal mundur juga memakai rata-rata saat dicatat, supaya
  transaksi yang sudah ada tidak berubah nilainya.
- Barang sisa dikembalikan dari pengeluaran asalnya, dengan harga saat barang itu keluar.
- Stok tidak bisa diketik langsung. Hasil hitung fisik yang berbeda diajukan sebagai
  selisih dan baru mengubah stok setelah disetujui. Kekurangannya menjadi biaya proyek yang
  tidak ditagihkan ke klien.
- Transaksi yang salah dibatalkan dengan transaksi pembalik. Hanya peran dengan izin
  menyetujui stok yang bisa membatalkan, dan alasannya tercatat. Pembaliknya bertanggal hari
  pembatalan, supaya Buku Material periode lama tidak berubah. Karena itu catatan penggantinya
  juga memakai tanggal hari ini.
- Gudang pusat dipakai beberapa proyek. Nomor dan persetujuan dokumennya mengikuti proyek
  tempat transaksi dicatat.
- Setelah proyek selesai, sisa barang hanya bisa dipindahkan atau dicocokkan.
- Petugas Gudang mendapat kabar saat stok turun ke batas minimum.

## 4. Pekerja, absensi, dan lembur

### Pekerja dan absensi

```mermaid
flowchart TD
    A["Pekerja didaftarkan"] --> B["Masuk ke proyek, dengan tanggal mulai"]
    B --> C["Absensi harian diisi pengawas"]
    C --> D{"Masih dalam batas ubah?"}
    D -->|"ya"| C
    D -->|"tidak"| E["Koreksi diajukan dengan alasan"]
    E --> F{"Manajer Proyek"}
    F -->|"disetujui"| G["Absensi berubah"]
    F -->|"ditolak"| H["Absensi tetap"]
    C --> I["Hari kerja per orang dalam satu periode upah"]
    G --> I
```

- **Pekerja milik perusahaan.** Peran tingkat perusahaan melihat semuanya. Peran di proyek hanya
  melihat pekerja proyeknya, dan mendaftarkan pekerja untuk proyek itu.
- **Status** absensi: Hadir (1 hari), Setengah hari (0,5), Izin, Sakit, dan Alpa (0). Jam masuk dan
  pulang boleh kosong. Orang yang tidak bekerja tidak memiliki jam.
- Tombol *Isi sisanya hadir* memakai jam kerja golongan masing-masing dari Pengaturan.
- Absensi bisa diubah langsung sampai 2 hari sesudahnya. Setelah itu lewat koreksi yang disetujui.
  Pengawas tidak bisa menyetujui koreksinya sendiri.
- Seseorang paling banyak tercatat 1 hari kerja per tanggal di semua proyek. Pengawas diberi tahu
  bila seseorang sudah tercatat di proyek lain, tanpa nama proyeknya.
- Foto lapangan bisa dibuka semua anggota proyek. Surat dokter dan surat izin termasuk data pribadi.
- **NIK** ditampilkan tertutup. Peran dengan izin data pribadi membukanya dengan tombol *Lihat*, dan
  itu tercatat. Pengawas boleh mengisi NIK yang masih kosong, tetapi sesudahnya tidak bisa melihat
  atau menggantinya.
- **Tarif harian** diatur Admin Tenaga Kerja. Perubahannya berlaku mulai tanggal tertentu, jadi upah
  hari sebelumnya tidak berubah.

### Lembur

```mermaid
flowchart TD
    A["Tentukan pekerjaan dan jam selesai"] --> B{"Cara memilih"}
    B -->|"undian"| C["Sistem menyaring yang memenuhi syarat"]
    C --> D["Undian, yang jarang lembur lebih berpeluang"]
    B -->|"pilih langsung"| E["Pilih dari yang memenuhi syarat"]
    D --> F["Kesediaan setiap orang dicatat"]
    E --> F
    F -->|"ada yang tidak ikut"| G["Diganti cadangan atau orang lain"]
    G --> F
    F -->|"semua bersedia"| H{"Manajer Proyek"}
    H -->|"ditolak"| F
    H -->|"disetujui"| I["Jam selesai aktual dicatat"]
    I --> J["Masuk perhitungan upah"]
```

- **Rencana bukan bukti kerja.** Yang dibayar hanya jam aktual yang dicatat setelah lembur. Jam itu
  tidak bisa melewati jam yang disetujui, dan tidak bisa diisi sebelum waktunya lewat.
- **Yang memenuhi syarat**: tercatat hadir seharian, tidak pulang sebelum jam kerjanya selesai, belum
  ikut lembur lain pada tanggal itu, dan belum melewati batas per hari dan per minggu. Yang tidak
  memenuhi syarat tetap terlihat beserta alasannya.
- **Undian** hanya untuk hari yang sama. Bobotnya 1 / (1 + jumlah lembur dalam 14 hari sebelumnya, di
  semua proyek). Jumlah hari bisa diatur, dan 0 berarti peluang semua orang sama.
- Hasil undian tidak bisa diubah dengan tangan. Bila seseorang tidak ikut, penggantinya cadangan
  berikutnya di urutan undian. Orang itu tidak diundi lagi pada tanggal yang sama.
- Nomor undian, semua peserta, dan angkanya disimpan. Sistem mengundi ulang setiap kali halamannya
  dibuka dan menampilkan apakah hasilnya masih cocok.
- Mengundi ulang hanya bisa dengan membatalkan dan membuat lembur baru. Undian yang dibatalkan tetap
  tersimpan dan terlihat oleh penyetuju, beserta alasannya di Riwayat.
- **Kesediaan** harus tercatat untuk semua orang sebelum lembur diajukan. Bila jam selesainya
  diperpanjang, kesediaannya ditanyakan lagi.
- Lembur dihitung sejak jam kerja golongannya selesai: pukul 17.00 untuk Internal dan 16.00 untuk
  Eksternal, sampai paling lambat 18.00.
- Lembur hari sebelumnya boleh dicatat dengan pilih langsung, dan tetap perlu disetujui.
- Pengawas tidak bisa menyetujui lembur yang ia ajukan sendiri.
- Absensi orang yang ikut lembur tidak bisa diubah menjadi tidak hadir sebelum ia dikeluarkan dari
  lembur itu atau dicatat tidak jadi lembur.
- Jam aktual bisa diperbaiki sampai slip upahnya dibuat. Isi lama dan baru tercatat di Riwayat.

## 5. Kasbon dan upah mingguan

### Kasbon

```mermaid
flowchart TD
    A["Kasbon diajukan Admin Tenaga Kerja"] --> B{"Manajer Proyek"}
    B -->|"ditolak"| A
    B -->|"disetujui"| C["Dibayar hari Rabu"]
    C --> D["Dipotong dari upah mingguan"]
    C --> E["Dikembalikan tunai"]
    D --> F{"Sudah lunas?"}
    E --> F
    F -->|"belum"| G["Sisanya dibawa ke minggu berikutnya"]
    G --> D
    F -->|"ya"| H["Lunas"]
```

- Kasbon dijadwalkan ke Rabu terdekat, dan harinya bisa diatur. Beberapa kasbon yang sudah disetujui
  bisa dibayar sekaligus.
- Formulirnya menampilkan jumlah sisa kasbon orang itu dari semua proyek, dan kira-kira berapa minggu
  sampai lunas. Upah di proyek mana pun memotong kasbon yang sama.
- Pembayaran kasbon dan upah dicatat oleh Admin Tenaga Kerja atau penyetujunya, dan selalu setelah
  disetujui. Nama pencatat dan tanggalnya tersimpan di Riwayat.
- Tanggalnya boleh mundur. Sisa kasbon dari sebelum CONNEXIS dipakai dicatat dengan cara ini.
- Kasbon bukan biaya proyek. Yang menjadi biaya adalah upahnya.
- Penghapusan kasbon yang tidak tertagih belum tersedia.

### Upah mingguan

```mermaid
flowchart TD
    A["Absensi dan lembur minggu ini"] --> C["Upah dihitung dari catatan terbaru"]
    K["Kasbon yang sudah dibayar"] --> C
    P["Penyesuaian dengan keterangan"] --> C
    C --> D["Potongan dibatasi persentase maksimum"]
    D --> F{"Manajer Proyek, lalu Keuangan"}
    F -->|"ditolak atau ditarik"| C
    F -->|"disetujui"| G["Slip dikunci, biaya proyek tercatat"]
    G --> H["Dibayar per orang atau sekaligus"]
    G --> E["Sisa kasbon dibawa ke minggu berikutnya"]
```

- **Per proyek dan per minggu.** Orang yang bekerja di dua proyek menerima dua slip.
- Selama belum diajukan, jumlahnya selalu mengikuti absensi, lembur, kasbon, dan tarif terbaru. Saat
  diajukan, slipnya disimpan. Absensi dan lembur di dalamnya tidak bisa diubah lagi.
- Pengajuan ditolak sistem bila angkanya sudah berubah sejak halaman dibuka, bila ada pekerja tanpa
  tarif harian, atau bila periodenya belum selesai.
- Halamannya memberi tahu hal yang bisa membuat upah kurang: hari tanpa absensi, lembur yang jam
  aktualnya belum dicatat, dan minggu sebelumnya yang belum dibuat.
- Absensi atau lembur yang baru dicatat setelah periodenya disetujui dibayar di periode berikutnya,
  dengan tulisan *periode sebelumnya* pada slip.
- **Penyesuaian** berupa tambahan, kelebihan bayar minggu lalu, potongan lain, atau batas kasbon yang
  lebih kecil untuk minggu itu. Semuanya memerlukan keterangan dan tercatat di Riwayat.
- **Kasbon** yang paling lama dilunasi lebih dulu. Yang ikut dipotong hanya kasbon yang uangnya sudah
  diberikan sampai hari pembayaran upah.
- **Setelah disetujui** periode hanya bisa dibatalkan oleh penyetuju, dan hanya selama belum ada yang
  dibayar. Biaya dan potongannya dibalik di hari terakhir minggu itu, bukan dihapus. Setelah ada yang dibayar, kesalahan
  diperbaiki lewat penyesuaian di minggu berikutnya.
- **Biaya proyek** dicatat per jabatan: hari kerja, jam lembur, dan jam kerja di hari libur, tanpa
  nama pekerja. Potongan kasbon tidak mengurangi biaya, karena upahnya tetap dibayar penuh.

### Yang dicetak

| Dokumen | Dibuka dari | Bisa dicetak sejak |
|---|---|---|
| Surat perintah kerja lembur (SPKL) | Halaman lembur | Lembur disetujui. Setelah jam aktual diisi, jam itu ikut tercetak |
| Tanda terima kasbon | Halaman kasbon | Kasbon disetujui |
| Slip upah, satu orang atau semua orang | Halaman upah dan halaman slip | Upah disetujui penuh |
| Tanda terima upah seminggu, dengan kolom tanda tangan | Halaman upah | Upah disetujui penuh |
| Rekap kehadiran, lembur, upah, dan kasbon | Halaman masing-masing, lalu menu Laporan | Kapan saja. Rekap upah hanya memuat upah yang sudah disetujui |

- Slip dicetak sampai tiga lembar per halaman A4, dengan garis potong.
- Satu minggu upah masuk ke rekap bulan yang memuat **hari terakhirnya**, supaya tidak terhitung dua
  kali.
- Rekap kasbon berjalan seperti buku kas: sisa sebelum periode, kasbon baru, potongan dari upah,
  pengembalian tunai, lalu sisa di akhir periode.

### Cara menghitung

Contoh perhitungan, tarif Rp150.000 per hari, 6 hari kerja seminggu:

| Komponen | Perhitungan | Jumlah |
|---|---|---:|
| Kehadiran | 6 hari x Rp150.000 | Rp900.000 |
| Upah per jam | Rp150.000 x 25 / 173 | Rp21.676 |
| Lembur | 2 hari x 1 jam x 1,5 x upah per jam | Rp65.029 |
| **Pendapatan** | | **Rp965.029** |
| Kasbon yang belum lunas | | Rp600.000 |
| Batas potongan | 30% x Rp965.029 | Rp289.508 |
| **Diterima minggu ini** | Rp965.029 - Rp289.508 | **Rp675.521** |
| Sisa kasbon | Rp600.000 - Rp289.508 | Rp310.492 |

Slip selalu menampilkan rincian ini.

- **Hari Minggu dan hari libur nasional** dihitung sebagai lembur hari libur. Dengan 6 hari kerja
  seminggu, 7 jam pertama dibayar 2 kali upah per jam, jam berikutnya 3 kali, lalu 4 kali. Setengah hari
  dihitung setengah dari 7 jam. Daftar hari libur diisi di halaman Pekerja.
- Batas potongan dibulatkan ke bawah ke rupiah utuh, supaya tidak pernah terlewati.
- Potongan lain didahulukan, dan kasbon memakai sisa ruangnya. Seluruh potongan bersama-sama tidak
  boleh melewati 50% pendapatan.

## 6. Alat

### Dari permintaan sampai alat ada di proyek

```mermaid
flowchart TD
    A["Permintaan disetujui"] --> B{"Dipenuhi dari mana"}
    B -->|"gudang perusahaan"| C["Dikirim ke proyek"]
    B -->|"sewa"| D["Sewa disetujui Manajer Proyek, lalu Keuangan"]
    B -->|"beli"| E["PO dan penerimaan barang"]
    D --> F["Kedatangan dan kondisinya dicatat"]
    E --> G["Satu catatan dibuat untuk setiap unit"]
    C --> H["Ada di proyek"]
    F --> H
    G --> H
    H --> I["Pemakaian harian"]
    I --> J["Biaya internal dan harga klien"]
```

Satu permintaan boleh dipenuhi dengan ketiga cara sekaligus. Jumlah seluruhnya tidak bisa melebihi
yang disetujui. Alat habis pakai, misalnya mata bor, tetap masuk stok gudang seperti material.

### Siklus hidup satu unit

```mermaid
stateDiagram-v2
    [*] --> Tersedia: masuk
    Tersedia --> Tersedia: pindah lokasi
    Tersedia --> Dipakai: diserahkan ke pemakai
    Dipakai --> Tersedia: kembali dari pemakai
    Tersedia --> Diperbaiki
    Dipakai --> Diperbaiki
    Diperbaiki --> Tersedia: selesai diperbaiki
    Tersedia --> Hilang
    Dipakai --> Hilang
    Diperbaiki --> Hilang
    Hilang --> Tersedia: ditemukan
    Tersedia --> KembaliKeVendor: khusus alat sewa
    Diperbaiki --> KembaliKeVendor: khusus alat sewa
    Tersedia --> Dihapus: khusus milik sendiri
    Diperbaiki --> Dihapus: khusus milik sendiri
    Hilang --> Dihapus
    KembaliKeVendor --> [*]
    Dihapus --> [*]
```

- Lokasi dan status adalah dua hal berbeda. Alat bisa *Tersedia* di gudang perusahaan atau di proyek.
- Setiap perpindahan menjadi berita acara bernomor, dengan kondisi sebelum dan sesudah, nama kedua
  pihak, dan foto bila ada. Beberapa alat bisa dicatat sekaligus.
- Tanggalnya boleh mundur, tetapi tidak lebih awal dari catatan terakhir alat itu.
- Catatan yang salah dibatalkan dengan alasan, dimulai dari yang terbaru. Tidak ada yang dihapus.
- Alat rusak berat tidak bisa diserahkan. Alat yang lewat tanggal janji kembali ditandai kuning.
- Alat sewa terikat pada proyek dan vendornya, jadi tidak bisa dipindahkan ke proyek lain.

### Pemakaian dan biaya

| | Milik sendiri | Sewa |
|---|---|---|
| Dasar biaya | Tarif internal per hari atau per jam pakai | Tarif sewa per jam, hari, minggu, atau bulan |
| Hari menganggur atau rusak | Tidak dibiayai | Ikut dibiayai, kecuali sewa per jam |
| Kapan tercatat | Langsung saat pemakaian harian disimpan | Saat petugas memilih *Catat biaya* |

- Setiap unit diisi satu dari empat: *Dipakai*, *Setengah hari*, *Menganggur*, atau *Rusak*. Jam pakai
  wajib untuk alat yang dihitung per jam.
- Alat yang sedang diperbaiki hanya bisa dicatat *Rusak*.
- Tombol *Isi sisanya dipakai* mengisi semua yang masih kosong, dan alat di bengkel terisi *Rusak*.
- Harga beli tidak dibebankan ke proyek. Yang dibebankan tarif internalnya, supaya satu alat bisa
  dipakai banyak proyek.
- Nilai pada sewa yang disetujui adalah perkiraan. Biaya proyek dihitung dari tanggal datang sampai
  tanggal kembali, dan hari datang serta hari kembali ikut dihitung.
- Seminggu dihitung 7 hari dan sebulan 30 hari. Jumlah hasil hitungan bisa diganti dengan keterangan,
  misalnya karena ada batas jam minimum.
- Biaya mobilisasi masuk saat alat pertama datang.
- Sewa ditutup setelah semua alat kembali dan seluruh harinya dibiayai. Bila alat kembali terlambat,
  masa sewanya diperpanjang dulu oleh penyetujunya.
- Pengingat dikirim sekali, 3 hari sebelum masa sewa berakhir.

## 7. Penerbitan laporan

```mermaid
flowchart TD
    A["Pilih laporan, proyek, dan periode"] --> B{"Pilih versi"}
    B -->|"internal"| C["Biaya, upah, dan selisih ditampilkan"]
    B -->|"eksternal"| D["Hanya volume, hari kerja, jam, dan harga klien"]
    C --> E["PDF bertanda Internal, tidak untuk diedarkan"]
    D --> F["Pratinjau diperiksa petugas"]
    F --> G["Diterbitkan dengan nomor dan masuk arsip"]
    G --> H["Dikirim ke klien di luar aplikasi"]
```

Rekap upah, rekap kasbon, dan rekap biaya folder hanya punya versi internal, jadi alur eksternal di
atas tidak berlaku untuk ketiganya.

**Rekap biaya proyek** menggabungkan material, tenaga kerja, alat, dan angkutan dalam satu PDF. Sebelum versi
eksternalnya bisa dibuat:

1. Upah semua minggu yang berakhir di periode itu sudah disetujui.
2. Biaya sewa alat sudah dicatat, dan alat yang dipakai punya tarif internal.
3. Volume semua angkutan yang tanggalnya sudah lewat sudah dicatat.
4. Semua biaya yang ditagihkan punya harga klien.

Bila ada yang belum, halaman Laporan menyebutkan apa yang kurang dan di halaman mana
menyelesaikannya. Rekap satu folder dibuka dari daftar proyek, tombol **Rekap biaya** di dalam folder.

Bila data berubah setelah PDF eksternal terbit, dokumen lama tidak ikut berubah.
Petugas menerbitkan revisi dengan nomor baru yang merujuk ke dokumen sebelumnya. Satu PDF
hanya direvisi satu kali. Koreksi berikutnya dibuat dari revisi terbarunya.

**Harga klien** dihitung otomatis saat biaya dicatat, misalnya saat barang keluar atau upah disetujui, memakai margin yang berlaku pada
tanggal itu.

- Bila marginnya belum diatur, halaman Laporan menyebutkan bidangnya, dan PDF berharga
  belum bisa dibuat. Setelah margin diatur, pilih **Hitung harga**.
- Bila margin diubah setelah biaya dicatat, harga lama tetap berlaku sampai petugas
  memilih **Hitung ulang harga klien** untuk periode itu. PDF yang sudah terbit tidak berubah.
- Barang yang kembali memakai harga saat keluar.

## 8. Logistik

```mermaid
flowchart TD
    A["Pengawas meminta angkutan, tanpa tarif"] --> B["Petugas Logistik mengisi pelaksana dan tarif"]
    B --> C{"Manajer Proyek, lalu Keuangan"}
    C -->|"ditolak"| B
    C -->|"disetujui"| D["Order dicetak dan diangkut"]
    C -->|"disetujui"| E["Uang muka, bila ada"]
    D --> F["Pengawas mencatat volume aktual"]
    F --> G["Biaya internal dan harga klien"]
    F --> H["Sisa dibayar bertahap sampai lunas"]
    E --> H
```

Petugas Logistik juga bisa membuat order sendiri tanpa permintaan. Permintaan yang masuk langsung
diberitahukan kepadanya.

**Muatan dan tarif.** Setiap muatan punya volume, satuan, dan tarif per satuan: rit, m³, ton, atau
satuan lain di Katalog. Tarif diisi menurut yang dibayar ke pelaksana. Untuk kendaraan sendiri, isinya
biaya solar dan sopir. Bila angkutan membawa barang dari sebuah PO, nomor PO dapat dicantumkan
sebagai rujukan.

**Volume aktual.** Yang disetujui adalah perkiraan. Setelah diangkut, volume dicatat dari surat jalan
dan biaya proyek mengikuti volume itu, pada tanggal selesainya.

- Bila biayanya melebihi yang disetujui, alasannya wajib ditulis.
- Bila melebihinya lebih dari 10%, hanya penyetuju angkutan yang bisa mencatatnya. Batas ini ada di Pengaturan.
- Order yang tanggalnya sudah lewat tanpa catatan volume ditandai di daftar, dan menahan PDF untuk klien.
- Volume yang salah dibatalkan oleh penyetuju dengan alasan, lalu dicatat ulang.

**Pembayaran.** Uang muka bisa dicatat setelah order disetujui, paling banyak sebesar nilai yang
disetujui. Setelah volume dicatat, sisanya dihitung dari biaya aktual dan boleh dibayar beberapa kali.
Bila sudah telanjur lebih, uang yang kembali dicatat sebagai baris sendiri. Order yang sudah dibayar
baru bisa dibatalkan setelah uangnya tercatat kembali. Catatan pembayaran yang salah hanya bisa
dibatalkan oleh penyetuju, dan tetap terlihat. Ini catatan per order, bukan buku utang vendor: tidak
ada jatuh tempo atau rekap utang.

## 9. Pengaturan yang bisa diubah dari sistem

Semua nilai ini diubah lewat menu Pengaturan, tanpa mengubah kode.

| Pengaturan | Nilai awal | Berlaku per | Diubah oleh |
|---|---|---|---|
| Jam kerja Internal | 07.00 sampai 17.00 | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Jam kerja Eksternal | 08.00 sampai 16.00 | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Batas akhir lembur | 18.00 | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Batas lembur sehari | 4 jam | Perusahaan | Admin |
| Batas lembur seminggu | 18 jam | Perusahaan | Admin |
| Riwayat lembur yang mengurangi peluang undian | 14 hari. 0 berarti peluang sama | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Penyetuju lembur | Manajer Proyek | Perusahaan | Admin |
| Batas mengubah absensi langsung | 2 hari | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Penyetuju koreksi absensi | Manajer Proyek | Perusahaan | Admin |
| Awal periode upah | Minggu | Perusahaan | Admin |
| Hari pembayaran upah | Sabtu | Perusahaan | Admin |
| Hari kerja seminggu | 6 hari | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Kerja di hari Minggu dan hari libur | Dibayar sebagai lembur hari libur | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Izin dan sakit | Tidak dibayar | Perusahaan | Admin |
| Cara menghitung upah lembur | Kelipatan upah per jam. Pilihan lain: tarif tetap per jam | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Lembur jam pertama dan jam berikutnya | 150% dan 200% | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Hari pembayaran kasbon | Rabu | Perusahaan | Admin |
| Batas potongan kasbon | 30% dari pendapatan periode itu | Perusahaan | Admin |
| Batas seluruh potongan | 50% dari pendapatan periode itu | Perusahaan | Admin |
| Penyetuju kasbon | Manajer Proyek | Perusahaan | Admin |
| Penyetuju upah mingguan | Manajer Proyek, lalu Petugas Keuangan | Perusahaan | Admin |
| Penyetuju dokumen proyek | Manajer Proyek, satu tahap. Bisa sampai lima tahap | Perusahaan | Admin |
| Penyetuju permintaan barang | Manajer Proyek | Perusahaan | Admin |
| Penyetuju PO | Manajer Proyek, lalu Petugas Keuangan | Perusahaan | Admin |
| Penyetuju selisih stok | Manajer Proyek | Perusahaan | Admin |
| Tarif PPN dan dasar pengenaannya | 12% dari 11/12 harga, sama dengan 11% | Perusahaan | Admin |
| PPN pembelian dihitung sebagai biaya | Ya | Perusahaan | Admin |
| Batas mengubah pemakaian alat | 7 hari. Setelahnya hanya penyetuju alat, misalnya Manajer Proyek | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Pengingat sebelum masa sewa berakhir | 3 hari | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Penyetuju sewa alat | Manajer Proyek, lalu Petugas Keuangan | Perusahaan | Admin |
| Tarif internal alat | Diisi admin di menu Daftar alat | Perusahaan atau proyek | Admin, Petugas Keuangan |
| Batas kelebihan volume angkutan | 10% di atas nilai yang disetujui | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Penyetuju order angkutan | Manajer Proyek, lalu Petugas Keuangan | Perusahaan | Admin |
| Batas beli tunai sekali belanja | Rp5.000.000. Isi 0 untuk melarang | Perusahaan atau proyek | Admin, Manajer Proyek untuk proyeknya |
| Bon wajib sebelum barang masuk stok | Ya | Perusahaan | Admin |
| Format nomor dokumen | `{URUT}/{JENIS}/{PROYEK}/{BULAN}/{TAHUN}`, misalnya 001/DOK/RUKO-TS/XII/2026 | Perusahaan | Admin |
| Ukuran berkas terbesar | 10 MB, tetapi tidak melebihi batas server | Perusahaan | Admin |
| Notifikasi lewat email | Mati, sampai pengiriman email di hosting dicoba | Perusahaan | Admin |
| Margin keuntungan | Diisi admin saat pertama kali | Perusahaan, proyek, modul, kategori, atau barang | Admin, Petugas Keuangan |

- Setiap perubahan memiliki **tanggal mulai berlaku** dan tercatat siapa yang
  mengubahnya.
- Slip upah, harga, dan laporan yang sudah final tidak ikut berubah.
- Margin dapat berupa persentase atau nominal rupiah. Aturan yang paling spesifik
  yang dipakai.
- Selama margin untuk suatu biaya belum diisi, PDF eksternal yang memuatnya tidak
  bisa diterbitkan. Ini mencegah biaya internal tercetak sebagai harga klien.
- Batas potongan kasbon di atas 50% meminta konfirmasi tambahan, karena melewati
  batas pada peraturan pengupahan.
