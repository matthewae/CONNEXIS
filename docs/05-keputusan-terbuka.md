# Keputusan terbuka dan catatan regulasi

Asumsi di bawah dipakai sampai dikonfirmasi. Semuanya dibuat dapat diatur.

## 1. Pertanyaan bisnis

### Mengubah struktur, perlu dijawab sebelum Phase 3

| No. | Pertanyaan | Asumsi sementara | Yang berubah bila jawabannya berbeda |
|---|---|---|---|
| 1 | Apakah pekerja *Eksternal* orang yang berbeda dari pekerja *Internal*, atau orang yang sama yang dilaporkan ke klien dengan jam berbeda? | Orang yang berbeda. Total kehadiran seseorang tidak lebih dari satu hari per tanggal | Struktur absensi dan laporan klien |
| 2 | Harga klien dipakai sebagai rekap atau tagihan? Kontraknya biaya plus margin, atau harga per item pekerjaan (RAB)? | Rekap, dengan pola biaya plus margin | Bila menjadi tagihan, perlu termin, retensi, dan PPN keluaran. Bila berbasis RAB, harga klien tidak boleh dihitung dari pemakaian |
| 3 | Siapa kliennya: instansi pemerintah, swasta, atau keduanya? | Keduanya, ditentukan per proyek | Boleh tidaknya markup, format laporan, dokumen wajib |
| 4 | Apakah sinyal di lokasi proyek dapat diandalkan? | Ya. Aplikasi membutuhkan koneksi | Bila tidak, absensi dan penerimaan perlu mode offline dengan sinkronisasi |
| 5 | Perlukah melacak utang dan pembayaran ke toko atau vendor? | Tidak. Hanya pembayaran angkutan yang dicatat | Tambahan tagihan vendor, jatuh tempo, dan pembayaran bertahap |
| 6 | Apakah ada proyek berjalan yang datanya harus dipindahkan? | Hanya saldo awal stok dan sisa kasbon | Perlu alat impor dari Excel |

### Cukup diatur, bisa dijawab sambil berjalan

| No. | Pertanyaan | Asumsi sementara |
|---|---|---|
| 7 | Biaya material diakui saat dibeli atau saat dipakai? | Saat dipakai |
| 8 | Apakah perusahaan PKP, sehingga PPN pembelian dapat dikreditkan? | Tidak. PPN masuk ke biaya material |
| 9 | Lembur dihitung dengan rumus peraturan atau tarif tetap? | Rumus peraturan, termasuk tarif hari libur |
| 10 | Hari kerja 5 atau 6 hari? Berapa lama istirahat? | 6 hari, istirahat 1 jam |
| 11 | Periode upah dan hari bayarnya? | Minggu sampai Sabtu, dibayar Sabtu |
| 12 | Berapa tingkat persetujuan, dan adakah batas nilai? | Satu tingkat oleh Manajer Proyek. PO juga disetujui Keuangan |
| 13 | Bagaimana biaya alat dibebankan ke proyek? | Milik sendiri: tarif internal per hari pakai. Sewa: seluruh masa sewa, termasuk hari menganggur |
| 14 | Metode nilai stok? | Rata-rata bergerak |
| 15 | Apakah PPh 21 dan BPJS perlu dihitung? | Belum. Tersedia tempat untuk potongan tambahan |
| 16 | Paket Rumahweb dan domain yang dipakai? | Medium, dengan subdomain khusus |

## 2. Hal pada spesifikasi yang perlu perhatian

**Jam kerja internal 07:00 sampai 17:00.** Dengan istirahat 1 jam, ini 9 jam
kerja. Batas normal adalah 7 jam per hari (6 hari kerja) atau 8 jam per hari
(5 hari kerja), sehingga kelebihannya berpotensi terhitung lembur sejak sebelum
pukul 17:00. Perlu keputusan perusahaan. Sistem akan menampilkan peringatan pada
halaman pengaturan jam kerja, bukan mengubah upah diam-diam.

**Swakelola dengan margin keuntungan.** Perpres 46/2025 mendefinisikan swakelola
sebagai pekerjaan yang dikerjakan sendiri oleh kementerian, lembaga, perangkat
daerah, ormas, atau kelompok masyarakat. Perusahaan kontraktor tidak disebut
sebagai pelaksana. Pada proyek pemerintah, posisi perusahaan dan boleh tidaknya
margin perlu dipastikan dari kontrak. Karena itu proyek memiliki jenis kontrak,
dan pada `government_swakelola` markup nonaktif sampai diizinkan admin.

**Lembur yang dipilih acak.** Lembur membutuhkan persetujuan pekerja. Pemilihan
acak aman dipakai untuk membagi giliran, tetapi tidak bisa menggantikan
persetujuan dan bukti jam kerja aktual. Alur lembur sudah memuat keduanya.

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
| Upah per jam pekerja harian | Upah sehari x 25 (6 hari kerja) atau x 21 (5 hari kerja), dibagi 173 | Sumber yang sama |
| Batas potongan upah | Maksimal 50% dari setiap pembayaran upah, potongan utang berdasarkan perjanjian tertulis | [Hukumonline, PP 36/2021](https://www.hukumonline.com/klinik/a/gaji-ditahan-karena-berutang-pada-perusahaan-lt5163d1388c774/) |
| PPh 21 harian | Upah sampai Rp450.000 per hari 0%, di atasnya sampai Rp2.500.000 0,5% | [DDTC News, PMK 168/2023](https://news.ddtc.co.id/berita/nasional/1821744/buruh-harian-lepas-kena-pph-21-ini-ketentuan-dan-cara-hitungnya) (ringkasan pencarian) |
| PPN barang nonmewah | Tarif 12% dengan dasar 11/12, efektif 11% | [DJP, PMK 131/2024](https://www.pajak.go.id/id/node/113453) (ringkasan pencarian) |

Yang belum dipastikan:

- PP 36/2021 sudah diubah oleh PP 51/2023 dan PP 49/2025. Belum dicek apakah
  batas potongan 50% ikut berubah.
- Belum ada sumber 2026 yang menegaskan tarif PPN dan PPh 21 di atas tetap sama.
- Kewajiban perlindungan data KTP menurut UU 27/2022 belum dikaji rinci. Rancangan
  sudah memakai enkripsi, akses terbatas, dan pencatatan akses.
