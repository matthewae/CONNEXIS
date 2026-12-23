<?php

namespace App\Core\System;

use App\Core\Backup\BackupConnection;
use App\Core\Backup\BackupStore;
use App\Core\Documents\UploadLimit;
use App\Core\Settings\Settings;
use App\Core\Support\IndonesianNumber;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Measures what the application needs from the hosting. The advice names the cPanel menu to open.
 */
final class ServerChecks
{
    private const EXTENSIONS = ['curl', 'dom', 'fileinfo', 'gd', 'iconv', 'mbstring', 'openssl', 'pdo_mysql', 'simplexml', 'xmlreader', 'xmlwriter', 'zip', 'zlib'];

    /** What a report of the largest allowed size needs, with some room to spare. */
    private const SMALLEST_MEMORY = 256 * 1024 * 1024;

    /** The slowest cron on offer runs every hour. */
    private const SCHEDULER_MINUTES = 130;

    private const BACKUP_HOURS = 48;

    public function __construct(
        private readonly Application $app,
        private readonly BackupStore $backups,
        private readonly Settings $settings,
        private readonly SystemTasks $tasks,
    ) {}

    /**
     * Problems first.
     *
     * @return list<Check>
     */
    public function all(): array
    {
        $checks = [
            $this->mode(),
            $this->address(),
            $this->folder(),
            $this->environmentFile(),
            $this->php(),
            $this->memory(),
            $this->upload(),
            $this->database(),
            $this->storage(),
            $this->scheduler(),
            $this->backup(),
            $this->backupCopy(),
            $this->mail(),
        ];
        usort($checks, fn (Check $a, Check $b): int => $a->state->value <=> $b->state->value);

        return $checks;
    }

    /**
     * Failures that lose data when nobody notices them. Cheap enough for the home page.
     *
     * @return list<Check>
     */
    public function urgent(): array
    {
        if (! $this->app->isProduction()) {
            return [];
        }

        return array_values(array_filter(
            [$this->mode(), $this->scheduler(), $this->backup(), ...$this->backups->hasRemote() ? [$this->backupCopy()] : []],
            fn (Check $check): bool => $check->state !== CheckState::Good,
        ));
    }

    /**
     * Settings are read from a cache on the hosting, so a change in .env does nothing until the cache is renewed.
     */
    public function environmentIsStale(): bool
    {
        $cache = $this->app->getCachedConfigPath();
        $file = $this->app->environmentFilePath();

        return $this->app->configurationIsCached() && is_file($file) && filemtime($file) > filemtime($cache);
    }

    private function mode(): Check
    {
        $label = 'Mode aplikasi';

        return match (true) {
            ! $this->app->isProduction() => Check::warning($label, 'Pengembangan', 'Di hosting, isi APP_ENV=production di berkas .env.'),
            Config::boolean('app.debug') => Check::bad($label, 'Menampilkan rincian kesalahan', 'Isi APP_DEBUG=false di berkas .env. Rincian kesalahan bisa memuat kata sandi database.'),
            default => Check::good($label, 'Produksi'),
        };
    }

    private function address(): Check
    {
        $label = 'Alamat';
        $url = Config::string('app.url');

        return match (true) {
            ! str_starts_with($url, 'https://') => Check::warning($label, $url, 'Isi APP_URL dengan alamat https, dan nyalakan Force HTTPS Redirect di menu Domains cPanel.'),
            ! Config::boolean('session.secure') => Check::warning($label, $url, 'Isi SESSION_SECURE_COOKIE=true di berkas .env supaya sesi hanya terkirim lewat https.'),
            default => Check::good($label, $url),
        };
    }

    /**
     * Only the public folder may be reachable. Everything else holds passwords and documents.
     */
    private function folder(): Check
    {
        $label = 'Letak aplikasi';
        $isInside = str_contains(str_replace('\\', '/', $this->app->basePath()).'/', '/public_html/');

        return $isInside
            ? Check::warning($label, 'Di dalam public_html', 'Pindahkan folder aplikasi ke luar public_html, lalu arahkan document root subdomain ke folder public di dalamnya.')
            : Check::good($label, 'Di luar public_html');
    }

    private function environmentFile(): Check
    {
        return $this->environmentIsStale()
            ? Check::warning('Berkas .env', 'Berubah, belum dipakai', 'Tekan Terapkan .env di halaman ini.')
            : Check::good('Berkas .env', 'Sudah dipakai');
    }

    private function php(): Check
    {
        $missing = array_filter(self::EXTENSIONS, fn (string $extension): bool => ! extension_loaded($extension));

        return $missing === []
            ? Check::good('PHP', PHP_VERSION)
            : Check::bad('PHP', PHP_VERSION, 'Aktifkan ekstensi '.implode(', ', $missing).' di menu Select PHP Version cPanel.');
    }

    private function memory(): Check
    {
        $limit = (string) ini_get('memory_limit');
        $bytes = ini_parse_quantity($limit);

        return $bytes > 0 && $bytes < self::SMALLEST_MEMORY
            ? Check::warning('Memori PHP', $limit, 'Naikkan memory_limit menjadi 256M di Select PHP Version, bagian Options.')
            : Check::good('Memori PHP', $bytes > 0 ? $limit : 'Tanpa batas');
    }

    private function upload(): Check
    {
        $wanted = $this->settings->get('documents.max_size') * 1024 * 1024;
        $server = UploadLimit::serverBytes();

        return $server < $wanted
            ? Check::warning('Batas unggah', IndonesianNumber::fileSize($server), 'Pengaturan perusahaan mengizinkan '.IndonesianNumber::fileSize($wanted).'. Naikkan upload_max_filesize dan post_max_size di Select PHP Version, bagian Options.')
            : Check::good('Batas unggah', IndonesianNumber::fileSize($wanted));
    }

    private function database(): Check
    {
        $connection = DB::connection();

        if (! BackupConnection::isMySql($connection->getDriverName())) {
            $name = ucfirst($connection->getDriverName());

            return $this->app->isProduction()
                ? Check::bad('Database', $name, 'Pakai MariaDB dari hosting. Isi DB_CONNECTION=mariadb di berkas .env.')
                : Check::good('Database', $name);
        }

        $version = $connection->getServerVersion();
        $isMariaDb = $connection instanceof MySqlConnection && $connection->isMaria();
        $name = ($isMariaDb ? 'MariaDB ' : 'MySQL ').$version;

        return version_compare($version, $isMariaDb ? '10.3' : '8.0', '<')
            ? Check::bad('Database', $name, 'Aplikasi membutuhkan MariaDB 10.3 atau MySQL 8.0. Tanyakan ke Rumahweb.')
            : Check::good('Database', $name);
    }

    private function storage(): Check
    {
        $disk = Storage::disk('local');
        $name = 'periksa-'.bin2hex(random_bytes(4));
        $works = $disk->put($name, 'uji') && $disk->get($name) === 'uji' && $disk->delete($name);

        return $works
            ? Check::good('Penyimpanan berkas', 'Bisa ditulis')
            : Check::bad('Penyimpanan berkas', 'Tidak bisa ditulis', 'Beri izin 755 pada folder storage, dan pastikan ruang hosting belum penuh.');
    }

    private function scheduler(): Check
    {
        $task = $this->tasks->find(TaskName::Scheduler);
        $advice = 'Periksa menu Cron Jobs cPanel. Perintahnya ada di panduan pemasangan, dan harus memakai PHP 8.3 atau lebih baru.';

        return match (true) {
            $task?->succeeded_at === null => Check::bad('Cron', 'Belum pernah berjalan', $advice),
            $task->succeeded_at->lt(now()->subMinutes(self::SCHEDULER_MINUTES)) => Check::bad('Cron', "Berhenti sejak {$task->succeeded_at->translatedFormat('j M Y H.i')}", $advice),
            default => Check::good('Cron', "Terakhir {$task->succeeded_at->translatedFormat('j M H.i')}, PHP {$task->message}"),
        };
    }

    private function backup(): Check
    {
        $latest = $this->backups->latestDatabase();
        $task = $this->tasks->find(TaskName::Backup);

        if ($latest === null) {
            return Check::bad('Cadangan', 'Belum ada', $task->message ?? 'Tekan Cadangkan sekarang. Setelah cron terpasang, cadangan dibuat setiap malam.');
        }

        $value = "Terakhir {$latest->createdAt->translatedFormat('j M Y H.i')}";

        return match (true) {
            $task?->hasFailed() === true => Check::bad('Cadangan', $value, $task->message),
            $latest->createdAt->lt(now()->subHours(self::BACKUP_HOURS)) => Check::bad('Cadangan', $value, 'Cadangan malam tidak berjalan. Periksa cron.'),
            $this->backups->password() === null => Check::warning('Cadangan', $value, 'Isi BACKUP_PASSWORD di berkas .env, lalu simpan kata sandinya di luar hosting. Tanpa itu cadangan tidak bisa diunduh.'),
            default => Check::good('Cadangan', $value),
        };
    }

    private function backupCopy(): Check
    {
        $label = 'Salinan di luar hosting';

        if (! $this->backups->hasRemote()) {
            return Check::warning($label, 'Belum ada', 'Bila server hosting rusak, cadangan di dalamnya ikut hilang. Unduh cadangan secara berkala, atau atur BACKUP_DISK.');
        }

        $task = $this->tasks->find(TaskName::BackupCopy);

        return match (true) {
            $task?->hasFailed() === true => Check::bad($label, 'Gagal', $task->message),
            $task?->succeeded_at === null => Check::warning($label, 'Belum pernah', 'Tekan Cadangkan sekarang untuk mencobanya.'),
            $task->succeeded_at->lt(now()->subHours(self::BACKUP_HOURS)) => Check::bad($label, "Berhenti sejak {$task->succeeded_at->translatedFormat('j M Y H.i')}", 'Periksa cron.'),
            default => Check::good($label, "Terakhir {$task->succeeded_at->translatedFormat('j M Y H.i')}"),
        };
    }

    private function mail(): Check
    {
        $task = $this->tasks->find(TaskName::Mail);

        return match (true) {
            in_array(Config::string('mail.default'), ['log', 'array'], true) => Check::warning('Email', 'Belum diatur', 'Isi bagian MAIL_ di berkas .env. Tanpa email, kata sandi yang lupa hanya bisa diatur ulang oleh admin.'),
            $task?->hasFailed() === true => Check::bad('Email', 'Gagal terkirim', $task->message),
            $task?->succeeded_at === null => Check::warning('Email', 'Belum dicoba', 'Tekan Kirim email uji.'),
            default => Check::good('Email', "Terkirim {$task->succeeded_at->translatedFormat('j M Y H.i')}"),
        };
    }
}
