#!/bin/bash
#
# Memasang dan memperbarui CONNEXIS di hosting cPanel.
#
#   bash pasang.sh connexis-20261223-abc1234.zip   memasang paket, atau memperbarui ke paket itu
#   bash pasang.sh                                 memakai isi .env dan menyiapkan database
#
# Saat memperbarui: aplikasi ditutup, database dicadangkan, folder ditukar, lalu perubahan database
# dijalankan. Bila ada langkah yang gagal, versi lama dan datanya dikembalikan.
#
# Berkas .env, folder storage (dokumen, cadangan, log), dan setelan PHP dari cPanel dipertahankan.
#
# Bisa diatur dari luar, misalnya: TUJUAN=~/public_html/connexis bash pasang.sh paket.zip
#   TUJUAN  folder aplikasi, biasanya ~/connexis
#   PHP     lokasi PHP 8.3 atau lebih baru, bila tidak ditemukan sendiri

set -u

utama() {
    PHP="${PHP:-}"
    TUJUAN="${TUJUAN:-$HOME/connexis}"
    BARU="$TUJUAN-baru"
    LAMA="$TUJUAN-lama"
    PAKET="${1:-}"
    STORAGE_PINDAH=""

    cari_php

    if [ -z "$PAKET" ]; then
        siapkan
        return
    fi

    [ -f "$PAKET" ] || gagal "Paket $PAKET tidak ditemukan."
    ekstrak

    if [ ! -f "$TUJUAN/.env" ]; then
        pasang
    elif [ "$(cat "$TUJUAN/VERSION" 2> /dev/null)" = "$VERSI" ]; then
        rm -rf "$BARU"
        info "Versi $VERSI sudah terpasang. Tidak ada yang diubah."
    else
        perbarui
    fi
}

pasang() {
    if [ -d "$TUJUAN" ]; then
        # cPanel membuat folder ini lebih dulu ketika document root dipilih.
        if find "$TUJUAN" -type f ! -path '*/.well-known/*' ! -path '*/cgi-bin/*' ! -name .htaccess ! -name .user.ini ! -name php.ini | grep -q .; then
            rm -rf "$BARU"
            gagal "Folder $TUJUAN sudah berisi berkas lain. Pindahkan dulu isinya."
        fi

        bawa_setelan_cpanel
        rm -rf "$TUJUAN"
    fi

    mv "$BARU" "$TUJUAN" || gagal "Folder $TUJUAN tidak bisa dibuat."
    cp "$TUJUAN/resources/deploy/env.contoh" "$TUJUAN/.env" && chmod 600 "$TUJUAN/.env"
    artisan key:generate --force > /dev/null || gagal "Kunci aplikasi tidak bisa dibuat."
    "$PHP" -r '$f = $argv[1]; file_put_contents($f, preg_replace("/^BACKUP_PASSWORD=$/m", "BACKUP_PASSWORD=".bin2hex(random_bytes(16)), file_get_contents($f)));' "$TUJUAN/.env"

    info "Versi $VERSI terpasang di $TUJUAN."
    info ""
    info "Berikutnya:"
    info "  1. Isi $TUJUAN/.env"
    info "  2. Jalankan: bash pasang.sh"
}

siapkan() {
    [ -f "$TUJUAN/.env" ] || gagal "Aplikasi belum terpasang di $TUJUAN. Jalankan dengan nama paketnya: bash pasang.sh paket.zip"
    grep -q '^DB_DATABASE=.' "$TUJUAN/.env" || gagal "DB_DATABASE di $TUJUAN/.env masih kosong."

    chmod 600 "$TUJUAN/.env"
    artisan config:clear > /dev/null || gagal "Setelan lama tidak bisa dibersihkan. Periksa izin tulis folder $TUJUAN/bootstrap/cache."
    pasang_versi || gagal "Penyiapan belum selesai. Periksa bagian DB_ di $TUJUAN/.env, lalu jalankan lagi."

    info ""
    info "Aplikasi siap dipakai."
    info ""
    info "Bila belum ada akun, buat admin pertama:"
    info "  cd $TUJUAN && $PHP artisan connexis:create-admin"
    info ""
    info "Perintah untuk menu Cron Jobs cPanel, setiap 15 menit:"
    info "  $PHP $TUJUAN/artisan schedule:run >> /dev/null 2>&1"
    info ""
    info "Simpan APP_KEY dan BACKUP_PASSWORD dari berkas .env di luar hosting."
    info "Tanpa keduanya, cadangan tidak bisa dibuka lagi."
}

perbarui() {
    local hasil cadangan

    info "Memperbarui $(cat "$TUJUAN/VERSION" 2> /dev/null) ke $VERSI."
    artisan down --retry=60 > /dev/null || { rm -rf "$BARU"; gagal "Aplikasi tidak bisa ditutup. Tidak ada yang diubah."; }

    if ! hasil="$(artisan connexis:backup 2>&1)"; then
        artisan up > /dev/null
        rm -rf "$BARU"
        info "$hasil"
        gagal "Cadangan tidak bisa dibuat, jadi pembaruan dibatalkan. Versi lama tetap dipakai."
    fi

    cadangan="$(echo "$hasil" | grep -o 'connexis-[0-9-]*\.zip' | head -n 1)"
    info "Cadangan: $cadangan"

    if tukar_folder && artisan optimize:clear > /dev/null && pasang_versi && artisan up > /dev/null; then
        info ""
        info "Selesai. Versi $VERSI sudah dipakai. Versi sebelumnya ada di $LAMA."
        return
    fi

    info ""
    info "Pembaruan gagal. Mengembalikan versi lama."
    kembalikan_folder
    artisan connexis:restore "$cadangan" --force \
        || gagal "Versi lama sudah kembali tetapi datanya belum, jadi aplikasi tetap ditutup. Pulihkan $cadangan dengan connexis:restore."
    gagal "Versi lama dan datanya sudah dipakai lagi. Penyebabnya ada di pesan di atas."
}

pasang_versi() {
    artisan migrate --force && artisan connexis:sync && artisan optimize > /dev/null
}

tukar_folder() {
    cp -p "$TUJUAN/.env" "$BARU/.env" || return 1
    bawa_setelan_cpanel
    rm -rf "$LAMA" "$BARU/storage"
    mv "$TUJUAN/storage" "$BARU/storage" || return 1
    STORAGE_PINDAH=ya
    mv "$TUJUAN" "$LAMA" && mv "$BARU" "$TUJUAN"
}

# Bisa dipanggil dari titik mana pun tukar_folder berhenti.
kembalikan_folder() {
    if [ -d "$LAMA" ]; then
        [ -d "$TUJUAN" ] && mv "$TUJUAN" "$BARU"
        mv "$LAMA" "$TUJUAN"
    fi

    # Permintaan yang masuk di sela pertukaran bisa membuat folder storage kosong di versi lama.
    if [ "$STORAGE_PINDAH" = ya ]; then
        rm -rf "$TUJUAN/storage"
        mv "$BARU/storage" "$TUJUAN/storage" || gagal "Folder storage tidak bisa dikembalikan. Dokumen ada di $BARU/storage, pindahkan ke $TUJUAN/storage."
    fi

    rm -rf "$BARU"
}

# Versi PHP dan batas unggah yang dipilih di cPanel bisa tersimpan di folder public. Bila hilang,
# situs kembali ke PHP bawaan hosting yang terlalu lama untuk aplikasi ini.
bawa_setelan_cpanel() {
    local berkas

    for berkas in .htaccess public/.htaccess; do
        [ -f "$TUJUAN/$berkas" ] && sed -n '/BEGIN cPanel-generated/,/END cPanel-generated/p' "$TUJUAN/$berkas" >> "$BARU/$berkas"
    done

    for berkas in public/.user.ini public/php.ini public/.well-known; do
        [ -e "$TUJUAN/$berkas" ] && cp -Rp "$TUJUAN/$berkas" "$BARU/$berkas"
    done

    return 0
}

ekstrak() {
    rm -rf "$BARU"
    mkdir -p "$BARU" || gagal "Folder $BARU tidak bisa dibuat."

    if ! "$PHP" -r '$z = new ZipArchive; exit($z->open($argv[1], ZipArchive::CHECKCONS) === true && $z->extractTo($argv[2]) ? 0 : 1);' "$PAKET" "$BARU" || [ ! -f "$BARU/VERSION" ]; then
        rm -rf "$BARU"
        gagal "Paket $PAKET tidak bisa dibuka atau tidak lengkap. Unggah ulang, lalu coba lagi."
    fi

    # Hosting cPanel menolak menjalankan PHP dari berkas yang bisa ditulis oleh akun lain.
    chmod -R u=rwX,go=rX "$BARU"
    VERSI="$(cat "$BARU/VERSION")"
}

# Di cPanel, "php" sering masih versi lama walaupun situsnya sudah memakai versi baru.
cari_php() {
    local calon

    for calon in "$PHP" php /usr/local/bin/php /opt/cpanel/ea-php8{4,3}/root/usr/bin/php /opt/alt/php8{4,3}/usr/bin/php; do
        if [ -n "$calon" ] && "$calon" -r 'exit(PHP_VERSION_ID >= 80300 && PHP_SAPI === "cli" && extension_loaded("zip") ? 0 : 1);' > /dev/null 2>&1; then
            PHP="$(command -v "$calon")"
            return
        fi
    done

    gagal "PHP 8.3 atau lebih baru dengan ekstensi zip tidak ditemukan. Pilih PHP 8.3 dan aktifkan zip di menu Select PHP Version."
}

artisan() { (cd "$TUJUAN" && "$PHP" artisan "$@" < /dev/null); }

info() { echo "$1"; }

gagal() {
    echo "GAGAL: $1" >&2
    exit 1
}

# Harus di baris terakhir, supaya bash sudah membaca semuanya sebelum folder skrip ini dipindahkan.
utama "$@"; exit
