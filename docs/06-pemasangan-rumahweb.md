# Memasang CONNEXIS di Rumahweb

Panduan ini memakai cPanel Rumahweb, paket Medium ke atas. Untuk paket tanpa SSH, lihat
[bagian akhir](#tanpa-ssh). Nama menu cPanel bisa sedikit berbeda.

Contoh di bawah memakai akun cPanel `akuncpanel` dan alamat `connexis.contoh.com`. Ganti
dengan milik Anda.

> Jangan mengirim kata sandi cPanel, isi `.env`, atau `BACKUP_PASSWORD` lewat chat atau
> email, termasuk saat meminta bantuan. Kirim laporan PDF dari halaman Server saja.

## 1. Siapkan hosting

1. **Versi PHP.** Buka **Select PHP Version**, pilih **8.3** atau **8.4**, lalu Set as
   current. Setelan ini berlaku untuk semua situs di akun yang sama. Bila ada situs lain
   yang membutuhkan PHP lama, tanyakan dulu ke Rumahweb cara memisahkannya.
2. **Ekstensi PHP.** Di halaman yang sama, centang `curl`, `dom`, `fileinfo`, `gd`,
   `iconv`, `mbstring`, `openssl`, `pdo_mysql` (kadang bernama `nd_pdo_mysql`),
   `simplexml`, `xmlreader`, `xmlwriter`, `zip`, dan `zlib`. Yang tidak ada di daftar
   biasanya sudah menyatu dengan PHP. Halaman **Server** di aplikasi memeriksanya lagi.
3. **Batas unggah.** Di tab **Options**, isi `upload_max_filesize` 20M, `post_max_size`
   25M, dan `memory_limit` 256M.
4. **Database.** Buka **MySQL Databases**. Buat database `connexis`, pengguna
   `connexis`, lalu hubungkan keduanya dengan ALL PRIVILEGES. cPanel menambahkan nama akun
   di depannya, misalnya `akuncpanel_connexis`.
5. **Database uji.** Buat satu database lagi, `connexis_uji`, dan hubungkan ke pengguna yang
   sama. Ini untuk mencoba pemulihan cadangan.
6. **Subdomain.** Buka **Domains**, buat `connexis.contoh.com`, dan isi Document Root
   dengan `connexis/public`, bukan `public_html/...`.
7. **HTTPS.** Tunggu sertifikat AutoSSL aktif, lalu nyalakan **Force HTTPS Redirect** untuk
   subdomain itu. Tanpa https, login tidak akan berhasil.
8. **Email.** Buka **Email Accounts**, buat misalnya `no-reply@contoh.com`.

Bila Document Root tidak bisa diarahkan ke luar `public_html`, biarkan pilihan cPanel. Lalu
tambahkan `TUJUAN=~/public_html/connexis` di depan setiap perintah `pasang.sh`, sesuai
folder subdomainnya. Berkas `.htaccess` dalam paket menutup semua folder selain `public`,
tetapi letak di luar `public_html` tetap lebih aman.

## 2. Pasang aplikasi

Unggah `pasang.sh` dan `connexis-….zip` ke folder utama akun (`/home/akuncpanel`) lewat
**File Manager**. Jangan ekstrak zip-nya. Buka **Terminal** di cPanel, atau masuk lewat SSH,
lalu jalankan:

```bash
bash pasang.sh connexis-….zip
```

Aplikasi terpasang di `/home/akuncpanel/connexis`. Buka berkas `.env` di folder itu lewat
File Manager (nyalakan **Show Hidden Files** di Settings), lalu isi bagian yang bertanda ISI:

| Baris | Isi |
|---|---|
| `APP_URL` | `https://connexis.contoh.com` |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Dari langkah 4, lengkap dengan nama akun di depannya |
| `MAIL_HOST` | `mail.contoh.com`, atau alamat dari menu Connect Devices di Email Accounts |
| `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | Akun email dari langkah 8 |

Setelah disimpan, jalankan:

```bash
bash pasang.sh
```

Perintah ini membuat tabel database, lalu menampilkan dua hal yang Anda butuhkan: perintah
membuat admin pertama dan perintah untuk cron. Jalankan perintah admin, lalu masuk di
`https://connexis.contoh.com`.

**Simpan `APP_KEY` dan `BACKUP_PASSWORD`** dari berkas `.env` di tempat aman di luar hosting,
misalnya pengelola kata sandi. Tanpa `BACKUP_PASSWORD`, cadangan tidak bisa dibuka.

## 3. Pasang cron

Buka **Cron Jobs**, pilih **Once Per Fifteen Minutes** (`*/15 * * * *`), dan tempel perintah
dari langkah sebelumnya. Bentuknya:

```bash
/usr/local/bin/php /home/akuncpanel/connexis/artisan schedule:run >> /dev/null 2>&1
```

Pakai lokasi PHP yang ditampilkan `pasang.sh`, karena lokasi di atas belum tentu PHP 8.3.
Menitnya harus 0, 15, 30, atau 45.

## 4. Periksa

Masuk sebagai Super Administrator, buka **Pengaturan**, tab **Server**.

1. Tekan **Kirim email uji**, lalu periksa kotak masuk dan folder spam.
2. Tekan **Cadangkan sekarang**, lalu **Unduh**. Buka zip-nya dengan 7-Zip dan
   `BACKUP_PASSWORD`. Pembuka zip bawaan Windows bisa gagal membuka enkripsi ini.
3. Tunggu 15 menit dan muat ulang. Baris Cron harus menjadi **Baik**.
4. Tekan **Laporan PDF**. Bila PDF terbuka, pembuatan laporan sudah berjalan.
5. Buat satu proyek, lalu unggah foto dari ponsel dan buka lagi.
6. Coba pemulihan ke database uji. Data yang dipakai aplikasi tidak disentuh:

```bash
cd ~/connexis && php artisan connexis:restore --uji=akuncpanel_connexis_uji
```

Tahap 2c selesai bila semua baris **Baik**, kecuali Salinan di luar hosting, dan keenam
langkah di atas berhasil. Kirim laporan PDF-nya supaya hasilnya bisa dicatat.

Bila perintah `php` menampilkan kesalahan versi, ganti `php` dengan lokasi PHP yang
ditampilkan `pasang.sh`. Ini berlaku untuk semua perintah di panduan ini.

## Cadangan

| Yang dicadangkan | Kapan | Disimpan |
|---|---|---|
| Database | Setiap malam setelah pukul 01.00, atau saat cron berikutnya bila terlewat | 14 hari di server |
| Dokumen dan foto | Setiap malam, bila `BACKUP_DISK` sudah diatur | Di luar hosting, tidak dihapus |

**Simpan `APP_KEY` dari berkas `.env` di tempat aman di luar hosting**, misalnya di pengelola kata
sandi. NIK, alamat, dan KTP pekerja dienkripsi dengan kunci itu. Cadangan database dan berkas
tidak memuatnya. Bila kuncinya hilang atau diganti, data pribadi itu tidak bisa dibaca lagi oleh
siapa pun. Data lain tidak terpengaruh.

Selama `BACKUP_DISK` kosong, **dokumen belum punya salinan di luar hosting**, dan cadangan
database ikut hilang bila servernya rusak. Sampai tempat penyimpanan luar dipilih, lakukan
ini setiap minggu: jalankan perintah berikut, lalu unduh semua hasilnya dari halaman Server.

```bash
cd ~/connexis && php artisan connexis:backup --berkas
```

Mengembalikan database. Aplikasi ditutup sementara, dan data yang sedang dipakai dicadangkan
lebih dulu:

```bash
cd ~/connexis && php artisan connexis:restore connexis-20261223-010000.zip
```

Untuk mengembalikan dokumen, pakai nama yang diawali `berkas-`. Berkas yang masih ada tidak
ditimpa. Cadangan dari komputer Anda bisa dipakai setelah diunggah, dengan menulis alamat
lengkapnya.

## Memperbarui

Unggah paket baru ke folder utama, lalu:

```bash
bash pasang.sh connexis-….zip
```

Skrip menutup aplikasi, mencadangkan database, memasang versi baru, dan membukanya lagi.
Bila ada yang gagal, versi lama dan datanya dikembalikan sendiri. `.env`, dokumen, dan
setelan PHP cPanel tidak berubah.

Untuk kembali ke versi sebelumnya, jalankan perintah yang sama dengan paket lama.

## Membuat paket rilis

Di komputer pengembangan, setelah semua perubahan di-commit:

```bash
composer release
```

Hasilnya ada di `storage/app/rilis`: paket zip dan `pasang.sh`.

## Tanpa SSH

Paket Entry dan Small tidak memiliki SSH. Jalankan setiap perintah lewat **Cron Jobs**
dengan jadwal Once Per Fifteen Minutes (atau tersering yang tersedia), baca hasilnya di
`pasang.txt`, lalu **hapus cron itu**. Bila telanjur berjalan dua kali, tidak ada yang rusak.

```bash
bash /home/akuncpanel/pasang.sh /home/akuncpanel/connexis-….zip >> /home/akuncpanel/pasang.txt 2>&1
```

Setelah `.env` diisi:

```bash
bash /home/akuncpanel/pasang.sh >> /home/akuncpanel/pasang.txt 2>&1
```

Admin pertama. Kata sandi sementaranya tertulis di `pasang.txt`, dan wajib diganti saat
masuk. Hapus `pasang.txt` setelah itu:

```bash
/usr/local/bin/php /home/akuncpanel/connexis/artisan connexis:create-admin --nama="Nama Anda" --email=anda@contoh.com >> /home/akuncpanel/pasang.txt 2>&1
```

## Bila ada masalah

| Gejala | Yang diperiksa |
|---|---|
| Halaman putih atau galat 500 | Berkas terbaru di `connexis/storage/logs`, dan versi PHP di Select PHP Version |
| Login kembali ke halaman login atau "Sesi berakhir" | Buka dengan `https://`, dan pastikan Force HTTPS Redirect menyala |
| Tampilan tanpa warna dan susunan | Document root harus berakhiran `/public` |
| Perubahan `.env` tidak berpengaruh | Tekan **Terapkan .env** di halaman Server, atau jalankan `bash pasang.sh` |
| `PHP 8.3 … tidak ditemukan` | Tanyakan lokasi PHP 8.3 ke Rumahweb, lalu jalankan `PHP=/lokasi/php bash pasang.sh …` |
| Unggah gagal untuk foto besar | Batas unggah di Select PHP Version, tab Options |
| Muncul kabar bahwa NIK dan KTP pekerja tidak bisa dibuka | `APP_KEY` di `.env` berbeda dengan saat data disimpan. Kembalikan kunci lama, jangan menyimpan ulang NIK |
| Aplikasi tertulis sedang diperbarui terus | `cd ~/connexis && php artisan up` |
