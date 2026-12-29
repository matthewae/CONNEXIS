# Keputusan terbuka dan catatan regulasi

Asumsi di bawah dipakai sampai dikonfirmasi. Semuanya dibuat dapat diatur.

## Sudah dikonfirmasi

| Keputusan | Akibat pada rancangan |
|---|---|
| CONNEXIS hanya dipakai internal perusahaan | Tidak ada akun, peran, atau portal klien |
| Hasil PDF tersedia dalam dua versi, internal dan eksternal | Laporan dua versi dari catatan yang sama, lihat [arsitektur bagian 9](02-arsitektur.md#9-dokumen-dua-versi) |
| Jam kerja Internal 07.00 sampai 17.00, Eksternal 08.00 sampai 16.00, lembur sampai 18.00 | Dipakai apa adanya sebagai jam normal. Lembur dihitung setelah jam selesai |
| Batas potongan kasbon 30%, bisa diubah dari sistem | Nilai awal pengaturan, lihat [alur bagian 9](04-alur-dan-hak-akses.md#9-pengaturan-yang-bisa-diubah-dari-sistem) |
| Margin keuntungan bisa diubah dari sistem | Aturan margin per perusahaan, proyek, modul, kategori, atau barang |
| Utang ke vendor tidak dicatat | Tidak ada tagihan vendor, jatuh tempo, atau rekap utang. PO dan bon hanya dipakai untuk barang, stok, dan biaya. Pembayaran hanya dicatat pada order angkutan, karena diminta di spesifikasi |
| Rekap biaya untuk klien menghitung semua pekerja, Internal dan Eksternal | Dijumlahkan per jabatan tanpa nama. Rekap kehadiran untuk klien hanya memuat golongan Eksternal (nomor 1), jadi jumlah harinya bisa lebih kecil |
| Hosting memakai shared hosting Rumahweb | Lihat [arsitektur bagian 8](02-arsitektur.md#8-penyesuaian-untuk-shared-hosting-rumahweb) |

## 1. Pertanyaan bisnis

### Mengubah struktur

| No. | Pertanyaan | Asumsi sementara | Yang berubah bila jawabannya berbeda |
|---|---|---|---|
| 1 | Pada PDF eksternal, siapa saja yang muncul di rekap kehadiran: semua pekerja, atau hanya yang bergolongan *Eksternal*? | Hanya golongan *Eksternal*, dan mereka orang yang berbeda dari pekerja *Internal*. Hari dan jam yang tercetak sama dengan catatan absensi | Pengelompokan pekerja dan isi laporan kehadiran |
| 2 | PDF eksternal berfungsi sebagai rekap atau tagihan? Kontraknya biaya plus margin, atau harga per item pekerjaan (RAB)? | Rekap, dengan pola biaya plus margin | Bila menjadi tagihan, perlu termin, retensi, dan PPN keluaran. Bila berbasis RAB, harga klien tidak boleh dihitung dari pemakaian |
| 3 | Siapa kliennya: instansi pemerintah, swasta, atau keduanya? | Keduanya, ditentukan per proyek | Boleh tidaknya markup, format laporan, dokumen wajib |
| 4 | Apakah sinyal di lokasi proyek dapat diandalkan? | Ya. Halaman dibuka dan disimpan dengan koneksi. Isian absensi yang belum tersimpan bertahan 3 hari di ponsel | Bila tidak, absensi dan penerimaan perlu mode offline dengan sinkronisasi |
| 6 | Apakah ada proyek berjalan yang datanya harus dipindahkan? | Hanya saldo awal stok dan sisa kasbon | Perlu alat impor dari Excel |

### Cukup diatur, bisa dijawab sambil berjalan

| No. | Pertanyaan | Asumsi sementara |
|---|---|---|
| 7 | Biaya material diakui saat dibeli atau saat dipakai? | Saat dipakai |
| 8 | Apakah perusahaan PKP, sehingga PPN pembelian dapat dikreditkan? | Tidak. PPN masuk ke biaya material |
| 9 | Lembur dihitung dengan rumus peraturan atau tarif tetap? | Rumus peraturan, termasuk tarif hari libur untuk hari Minggu dan hari libur nasional. Keduanya bisa diganti di Pengaturan |
| 10 | Hari kerja 5 atau 6 hari seminggu? Ini menentukan upah per jam untuk lembur | 6 hari |
| 11 | Periode upah dan hari bayarnya? | Minggu sampai Sabtu, dibayar Sabtu |
| 12 | Berapa tingkat persetujuan, dan adakah batas nilai? | Satu tingkat oleh Manajer Proyek. PO dan upah mingguan juga disetujui Keuangan. Jumlah tahap sudah bisa diatur, batas nilai belum |
| 13 | Bagaimana biaya alat dibebankan ke proyek? | Milik sendiri: tarif internal per hari pakai. Sewa: seluruh masa sewa, termasuk hari menganggur |
| 14 | Metode nilai stok? | Rata-rata bergerak |
| 15 | Apakah PPh 21 dan BPJS perlu dihitung? | Belum. Nilainya bisa dimasukkan per orang sebagai *Potongan lain* pada slip |
| 16 | Paket Rumahweb dan domain yang dipakai? | Medium, dengan subdomain khusus |
| 17 | Apakah format nomor dokumen perusahaan sudah ada? | `001/DOK/RUKO-TS/XII/2026`, urut per jenis, proyek, dan tahun |
| 18 | Siapa yang boleh membuka KTP? | Administrator Perusahaan dan Admin Tenaga Kerja, selain pengunggahnya |
| 19 | Di mana salinan cadangan di luar hosting disimpan? | Belum ada. Cadangan diunduh manual sampai tempatnya dipilih |
| 20 | Berapa lama cadangan disimpan? | 14 hari di server, 90 hari di luar hosting, dokumen tidak dihapus |
| 21 | Berapa hari absensi boleh diubah tanpa persetujuan? | 2 hari, sehingga absensi Sabtu bisa dilengkapi hari Senin |
| 22 | Apakah izin dan sakit tetap dibayar? | Tidak. Hanya hari hadir dan setengah hari yang dihitung. Bisa diganti di Pengaturan menjadi sakit saja, atau sakit dan izin |
| 23 | Siapa yang boleh melihat tarif harian? | Peran dengan izin kasbon dan upah. Pengawas Lapangan melihat tarif pekerja di proyeknya |
| 24 | Bolehkah pekerja yang hadir setengah hari ikut lembur? | Tidak. Hanya yang hadir seharian |
| 25 | Berapa hari riwayat lembur yang dihitung dalam undian? | 14 hari, dari semua proyek |
| 26 | Apakah upah yang dibayar tunai dibulatkan, misalnya ke Rp500 atau Rp1.000? | Tidak. Slip menampilkan rupiah apa adanya |
| 27 | Pekerja yang bekerja di dua proyek dalam satu minggu menerima satu atau dua slip? | Dua, satu per proyek, karena penyetuju dan biayanya berbeda |
| 28 | Apakah rekap lembur untuk klien menyebutkan pekerjaannya, misalnya "pengecoran kolom lantai 2"? | Tidak. Klien melihat nama, jabatan, tanggal, dan jam. Pekerjaannya diketik bebas untuk rekan kerja, jadi bisa memuat catatan internal |
| 29 | Apakah klien perlu tahu alasan pekerja tidak hadir? | Tidak. Hari itu kosong di versi eksternal. Izin, sakit, dan alpa hanya ada di versi internal |
| 30 | Apakah semua proyek harus punya folder? | Tidak. Proyek tanpa folder tampil sendiri. Folder boleh berisi satu proyek |
| 31 | Apakah perlu rekap gabungan per folder, misalnya biaya SD dan SMP sekaligus? | Ada, khusus internal. PDF untuk klien tetap satu per proyek, karena nomor dan kontraknya per proyek |
| 32 | Sewa bulanan dihitung bagaimana bila alat kembali sebelum genap sebulan? | Per hari, dengan 30 hari sebulan dan 7 hari seminggu. Jumlahnya bisa diganti dengan keterangan |
| 33 | Apakah sewa per jam punya batas minimum, misalnya 50 jam sebulan? | Belum dihitung otomatis. Petugas mengganti jumlah jamnya saat mencatat biaya |
| 34 | Apakah klien ditagih untuk hari alat sewa menganggur? | Ya. Harga klien mengikuti biaya sewanya, jadi volume pada tabel harga bisa lebih besar daripada hari pakai. PDF tidak menjelaskan selisih itu |
| 35 | Siapa yang menyetujui sewa dan perpanjangannya? | Sewa: Manajer Proyek, lalu Keuangan. Perpanjangan: salah satu dari keduanya, langsung berlaku |
| 36 | Apakah biaya perbaikan dan alat hilang dibebankan ke proyek? | Belum dicatat. Perbaikan dan kehilangan baru tercatat sebagai riwayat alat |
| 37 | Berapa tarif internal setiap alat, dan siapa yang menetapkannya? | Diisi Administrator atau Keuangan. Selama kosong, PDF rekap alat untuk klien ditolak |
| 38 | Upah satu minggu yang melewati pergantian bulan masuk ke rekap biaya bulan mana? | Bulan yang memuat hari terakhir minggu itu, sama seperti rekap upah |
| 39 | Apakah selisih dihitung setelah biaya yang ditanggung perusahaan, misalnya barang hilang, tambahan upah, dan sakit yang dibayar? | Ya. Selisih adalah harga klien dikurangi seluruh biaya. Jumlah yang ditanggung perusahaan ditampilkan terpisah |
| 40 | Berapa margin untuk tenaga kerja dan angkutan? | Belum diatur. Selama kosong, PDF rekap biaya untuk klien ditolak. Angka 12% dan 10% di data contoh hanya contoh |
| 41 | Apakah tarif angkutan sudah termasuk pajak? | Ya, tarif adalah yang dibayar ke pelaksana. PPN dan PPh tidak dihitung terpisah |
| 42 | Berapa kelebihan volume angkutan yang masih wajar tanpa penyetuju? | 10% dari nilai yang disetujui |
| 43 | Siapa yang menyetujui order angkutan? | Manajer Proyek, lalu Keuangan. Tidak ada batas nilai, jadi order kecil pun melewati keduanya |
| 44 | Apakah klien perlu melihat rute, pelaksana, dan nomor kendaraan? | Tidak. Klien melihat tanggal, jenis, muatan, volume, dan harga |
| 45 | Angkutan yang berlangsung berhari-hari dicatat bagaimana? | Satu order per minggu atau per hari. Satu order punya satu tanggal selesai, dan seluruh biayanya masuk di tanggal itu |
| 46 | Transaksi stok yang dibatalkan mengurangi rekap bulan mana? | Bulan saat dibatalkan, supaya Buku Material yang sudah dicetak tetap cocok. Upah, sewa, dan angkutan memakai tanggal asalnya, karena bisa dihitung ulang untuk tanggal yang sama |

## 2. Hal pada spesifikasi yang perlu perhatian

**Jam kerja internal.** Perusahaan menetapkan pukul 07.00 sampai 17.00 sebagai
jam normal. Batas waktu kerja menurut peraturan dicantumkan di bagian 3 sebagai
catatan.

**Swakelola dengan margin keuntungan.** Perpres 46/2025 mendefinisikan swakelola
sebagai pekerjaan yang dikerjakan sendiri oleh kementerian, lembaga, perangkat
daerah, ormas, atau kelompok masyarakat. Perusahaan kontraktor tidak disebut
sebagai pelaksana. Pada proyek pemerintah, posisi perusahaan dan boleh tidaknya
margin perlu dipastikan dari kontrak. Karena itu proyek memiliki jenis kontrak,
dan pada `government_swakelola` markup nonaktif sampai diizinkan admin.

**Alat berat.** Peralatan tertentu, misalnya excavator dan crane, memerlukan dokumen kelayakan dan
operator berlisensi. CONNEXIS bisa menyimpan dokumennya sebagai dokumen proyek, tetapi belum
mengingatkan masa berlakunya. Jenis dokumen yang berlaku belum dikaji.

**Pajak atas sewa alat.** PPN sewa dihitung seperti pembelian. Pemotongan PPh atas sewa tidak
dihitung aplikasi, jadi perlu dipastikan ke konsultan pajak.

**Pajak dan izin angkutan.** Pemotongan PPh atas jasa angkutan tidak dihitung aplikasi. Izin buang tanah
dan puing, serta batas muatan kendaraan, juga tidak diperiksa. Suratnya bisa dilampirkan pada order.
Ketentuan yang berlaku belum dikaji.

**Lembur yang dipilih acak.** Lembur membutuhkan persetujuan pekerja. Pemilihan
acak aman dipakai untuk membagi giliran, tetapi tidak bisa menggantikan
persetujuan dan bukti jam kerja aktual. Sistem mencatat keduanya: kesediaan setiap orang sebelum
lembur diajukan, dan jam selesai setelah lembur berakhir. Kesediaan dicatat oleh pengawas, karena
pekerja tidak memiliki akun. Untuk bukti tertulis, foto atau pindaian surat lembur yang
ditandatangani pekerja bisa dilampirkan.

**Kategori kehadiran.** Spesifikasi meminta kategori yang bisa diatur. Yang tersedia tetap lima: hadir,
setengah hari, izin, sakit, dan alpa. Yang bisa diatur adalah dibayar atau tidaknya izin dan sakit.
Setiap kategori menentukan upah, lembur, dan rekap klien, jadi kategori baru perlu aturan hitungnya
lebih dulu.

**Jenis berkas dan kategori dokumen.** Keduanya tetap di dalam aplikasi: PDF, foto, Word, Excel, dan DWG.
Jenis berkas dibatasi demi keamanan, karena isi setiap berkas diperiksa sebelum disimpan.

## 3. Rujukan regulasi

Ini bahan untuk merancang sistem, bukan nasihat hukum. Nilainya disimpan sebagai
pengaturan dengan tanggal berlaku. Konfirmasikan ke konsultan pajak dan
ketenagakerjaan sebelum dipakai membayar upah.

| Topik | Ketentuan | Sumber yang dibaca |
|---|---|---|
| Definisi swakelola | Lihat bagian 2 | [Naskah Perpres 46/2025](https://bkd.jabarprov.go.id/ppid/storage/files/shares/Peraturan/PERPRES_NO_46_2025.pdf) |
| Waktu kerja | 7 jam per hari untuk 6 hari kerja, 8 jam untuk 5 hari kerja, 40 jam per minggu | [Hukumonline, PP 35/2021](https://www.hukumonline.com/klinik/a/hitung-upah-lembur-lt4b7e3965556d3) |
| Batas lembur | 4 jam per hari, 18 jam per minggu, dengan persetujuan tertulis atau digital | Sumber yang sama |
| Upah lembur hari kerja | Jam pertama 1,5 kali, berikutnya 2 kali upah per jam | Sumber yang sama |
| Upah lembur hari istirahat dan libur resmi, 6 hari kerja | Jam 1 sampai 7 dibayar 2 kali, jam 8 dibayar 3 kali, jam 9 sampai 11 dibayar 4 kali upah per jam. Bila libur resmi jatuh pada hari kerja terpendek, batasnya jam ke-5, 6, dan 9 | [Hukumonline, PP 35/2021 Pasal 31](https://www.hukumonline.com/klinik/a/lembur-pada-hari-libur-mingguan-dan-atau-libur-resmi-lt4c286f2b3a1b8/) |
| Upah lembur hari istirahat dan libur resmi, 5 hari kerja | Jam 1 sampai 8 dibayar 2 kali, jam 9 dibayar 3 kali, jam 10 sampai 12 dibayar 4 kali upah per jam | Sumber yang sama |
| Upah per jam pekerja harian | Upah sehari x 25 (6 hari kerja) atau x 21 (5 hari kerja), dibagi 173 | Sumber yang sama |
| Batas potongan upah | Maksimal 50% dari setiap pembayaran upah, potongan utang berdasarkan perjanjian tertulis | [Hukumonline, PP 36/2021](https://www.hukumonline.com/klinik/a/gaji-ditahan-karena-berutang-pada-perusahaan-lt5163d1388c774/) |
| PPh 21 harian | Upah sampai Rp450.000 per hari 0%, di atasnya sampai Rp2.500.000 0,5% | [DDTC News, PMK 168/2023](https://news.ddtc.co.id/berita/nasional/1821744/buruh-harian-lepas-kena-pph-21-ini-ketentuan-dan-cara-hitungnya) (ringkasan pencarian) |
| PPN barang nonmewah | Tarif 12% dengan dasar 11/12, efektif 11% | [DJP, PMK 131/2024](https://www.pajak.go.id/id/node/113453) (ringkasan pencarian) |

Yang belum dipastikan:

- PP 36/2021 sudah diubah oleh PP 51/2023 dan PP 49/2025. Belum dipastikan apakah
  batas potongan 50% ikut berubah.
- Aturan hari kerja terpendek belum dihitung. Sistem selalu memakai 7 jam pertama untuk 6 hari kerja.
- Upah Internal dihitung dari tarif harian untuk pukul 07.00 sampai 17.00. Jam di atas 7 atau 8 jam
  sehari tidak dihitung sebagai lembur, sesuai jam kerja yang ditetapkan perusahaan.
- Belum ada sumber 2026 yang menegaskan tarif PPN dan PPh 21 di atas tetap sama.
- Kewajiban perlindungan data KTP menurut UU 27/2022 belum dikaji rinci, termasuk
  persetujuan pekerja dan berapa lama datanya boleh disimpan. NIK, alamat, dan berkas KTP
  sudah dienkripsi, aksesnya terbatas, dan setiap pembukaan tercatat.
