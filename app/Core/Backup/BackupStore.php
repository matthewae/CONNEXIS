<?php

namespace App\Core\Backup;

use App\Core\Support\BusinessRuleViolation;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Where backups are kept: a private folder on the server, and optionally a disk outside the hosting.
 *
 * The time is part of the name because a copied or restored file loses its own date.
 */
final class BackupStore
{
    public const DATABASE_PREFIX = 'connexis-';

    public const FILES_PREFIX = 'berkas-';

    private const FOLDER = 'backups';

    private const HOURS_FOR_TEMPORARY = 3;

    private const NAME = '/^(?:connexis|berkas)-(\d{8}-\d{6})(?:-\d+)?\.zip$/';

    public function password(): ?string
    {
        $password = Config::get('backup.password');

        return is_string($password) && $password !== '' ? $password : null;
    }

    /**
     * Whether a disk outside the hosting is set. Its settings can still be wrong.
     */
    public function hasRemote(): bool
    {
        return (string) Config::get('backup.remote_disk') !== '';
    }

    public function remote(): ?Filesystem
    {
        return $this->hasRemote() ? Storage::disk(Config::string('backup.remote_disk')) : null;
    }

    /**
     * Newest first.
     *
     * @return list<BackupFile>
     */
    public function all(): array
    {
        $files = [];

        foreach ($this->local()->files(self::FOLDER) as $path) {
            $name = basename($path);
            $createdAt = $this->createdAt($name);

            if ($createdAt !== null) {
                $files[] = new BackupFile($name, $this->local()->size($path), $createdAt);
            }
        }

        usort($files, fn (BackupFile $a, BackupFile $b): int => [$b->createdAt, $a->name] <=> [$a->createdAt, $b->name]);

        return $files;
    }

    public function latestDatabase(): ?BackupFile
    {
        return array_find($this->all(), fn (BackupFile $file): bool => $file->hasDatabase());
    }

    /**
     * The path of a backup by its name. Anything that is not a backup name is refused, so a name from
     * a web address can never point to another file.
     */
    public function path(string $name): string
    {
        if ($this->createdAt($name) === null || ! $this->local()->exists(self::FOLDER.'/'.$name)) {
            throw new BusinessRuleViolation('Cadangan ini sudah tidak ada di server.');
        }

        return $this->local()->path(self::FOLDER.'/'.$name);
    }

    public function isEncrypted(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $entry = $zip->statIndex(0);
        $zip->close();

        return ($entry['encryption_method'] ?? ZipArchive::EM_NONE) === ZipArchive::EM_AES_256;
    }

    /**
     * A path in the backup folder that is still free. An existing backup is never overwritten.
     */
    public function newPath(string $prefix, string $stamp): string
    {
        $this->local()->makeDirectory(self::FOLDER);
        $name = "{$prefix}{$stamp}.zip";

        for ($number = 2; $this->local()->exists(self::FOLDER.'/'.$name); $number++) {
            $name = "{$prefix}{$stamp}-{$number}.zip";
        }

        return $this->local()->path(self::FOLDER.'/'.$name);
    }

    /**
     * A path for data that is not encrypted yet. Delete the file when done.
     */
    public function temporaryPath(): string
    {
        $this->local()->makeDirectory(self::FOLDER);

        return $this->local()->path(self::FOLDER.'/sementara-'.bin2hex(random_bytes(8)));
    }

    /**
     * The hosting stops a process that takes too long, which leaves readable data behind.
     */
    public function deleteLeftovers(): void
    {
        foreach ($this->local()->files(self::FOLDER) as $path) {
            if ($this->createdAt(basename($path)) === null && $this->local()->lastModified($path) < now()->subHours(self::HOURS_FOR_TEMPORARY)->getTimestamp()) {
                $this->local()->delete($path);
            }
        }
    }

    /**
     * Copy a backup outside the hosting and check that all of it arrived.
     */
    public function copy(Filesystem $remote, string $path): void
    {
        $name = basename($path);
        $stream = fopen($path, 'rb');
        $isWritten = $stream !== false && $remote->writeStream($name, $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }

        if (! $isWritten || $remote->size($name) !== filesize($path)) {
            throw new BusinessRuleViolation('Cadangan sudah dibuat, tetapi gagal disalin ke penyimpanan di luar hosting.');
        }
    }

    /**
     * Delete old backups. The newest one always stays, even when backups stopped long ago.
     */
    public function pruneLocal(): void
    {
        $latest = $this->latestDatabase()?->name;
        $oldest = now()->subDays(Config::integer('backup.keep_local_days'));

        foreach ($this->all() as $file) {
            if ($file->name !== $latest && $file->createdAt->lt($oldest)) {
                $this->local()->delete(self::FOLDER.'/'.$file->name);
            }
        }
    }

    /**
     * Copies of documents stay, because each of them holds different files.
     */
    public function pruneRemote(): void
    {
        $remote = $this->remote();
        $oldest = now()->subDays(Config::integer('backup.keep_remote_days'));

        foreach ($remote?->files() ?? [] as $path) {
            if (str_starts_with($path, self::DATABASE_PREFIX) && ($this->createdAt($path)?->lt($oldest) ?? false)) {
                $remote->delete($path);
            }
        }
    }

    private function createdAt(string $name): ?Carbon
    {
        return preg_match(self::NAME, $name, $matches) === 1
            ? Carbon::createFromFormat('Ymd-His', $matches[1])
            : null;
    }

    private function local(): Filesystem
    {
        return Storage::disk('local');
    }
}
