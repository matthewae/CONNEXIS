<?php

namespace App\Core\Backup\Actions;

use App\Core\Backup\BackupArchive;
use App\Core\Backup\BackupConnection;
use App\Core\Backup\BackupStore;
use App\Core\Backup\DatabaseDump;
use App\Core\Documents\Models\DocumentVersion;
use App\Core\Documents\Models\PersonalFile;
use App\Core\Documents\PrivateFiles;
use App\Core\Support\BusinessRuleViolation;
use App\Core\System\AppVersion;
use App\Core\System\SystemTasks;
use App\Core\System\TaskName;
use Closure;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Saves the database, and copies it with new documents outside the hosting when a disk is set for that.
 */
final class RunBackup
{
    private const BYTES_PER_ARCHIVE = 200 * 1024 * 1024;

    public function __construct(
        private readonly BackupStore $store,
        private readonly DatabaseDump $dump,
        private readonly SystemTasks $tasks,
    ) {}

    /**
     * @param  bool  $withFiles  also archive documents that have no copy outside the hosting yet. This takes too long for a page
     * @return list<string> names of the archives
     */
    public function handle(bool $withFiles = false): array
    {
        $lock = Cache::lock('backup', 3600);

        if (! $lock->get()) {
            throw new BusinessRuleViolation('Pencadangan lain sedang berjalan. Tunggu sampai selesai.');
        }

        try {
            $this->store->deleteLeftovers();
            $stamp = now()->format('Ymd-His');
            $names = [$this->recorded(TaskName::Backup, fn (): string => $this->archiveDatabase($stamp))];
            $this->store->pruneLocal();

            if ($withFiles || $this->store->hasRemote()) {
                array_push($names, ...$this->recorded(TaskName::BackupCopy, fn (): array => $this->copyOut($names[0], $stamp, $withFiles)));
            }

            return $names;
        } finally {
            $lock->release();
        }
    }

    /**
     * Run a part of the backup and remember the result for the server page.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function recorded(TaskName $task, Closure $work): mixed
    {
        try {
            $result = $work();
        } catch (Throwable $exception) {
            $message = match (true) {
                $exception instanceof BusinessRuleViolation => $exception->getMessage(),
                $task === TaskName::BackupCopy => 'Cadangan sudah dibuat, tetapi belum tersalin ke luar hosting. Rinciannya ada di storage/logs.',
                default => 'Pencadangan gagal. Rinciannya ada di storage/logs.',
            };
            $this->tasks->failed($task, $message);
            report_unless($exception instanceof BusinessRuleViolation, $exception);

            throw new BusinessRuleViolation($message, previous: $exception);
        }

        $this->tasks->succeeded($task);

        return $result;
    }

    /**
     * @return list<string> names of the archives with documents
     */
    private function copyOut(string $database, string $stamp, bool $withFiles): array
    {
        $remote = $this->store->remote();

        if ($remote !== null) {
            if ($this->store->password() === null) {
                throw new BusinessRuleViolation('Salinan ke luar hosting membutuhkan BACKUP_PASSWORD di berkas .env.');
            }

            $this->store->copy($remote, $this->store->path($database));
        }

        $names = $withFiles ? $this->archiveFiles($stamp, $remote) : [];
        $this->store->pruneRemote();

        return $names;
    }

    private function archiveDatabase(string $stamp): string
    {
        $path = $this->store->newPath(BackupStore::DATABASE_PREFIX, $stamp);
        $sql = $this->store->temporaryPath();

        try {
            $connection = BackupConnection::open();
            $rows = $this->dump->write($connection, $sql);

            BackupArchive::create($path, $this->store->password(), [
                ...$this->manifest(),
                'driver' => $connection->getDriverName(),
                'tables' => $rows,
            ], [BackupArchive::DATABASE => $sql]);
        } finally {
            if (is_file($sql)) {
                unlink($sql);
            }
        }

        return basename($path);
    }

    /**
     * Files never change once stored, so each one has to leave the hosting only once.
     *
     * @return list<string>
     */
    private function archiveFiles(string $stamp, ?Filesystem $remote): array
    {
        $names = [];

        foreach ($this->batches() as $files) {
            $path = $this->store->newPath(BackupStore::FILES_PREFIX, $stamp);

            BackupArchive::create($path, $this->store->password(), [...$this->manifest(), 'files' => count($files)], array_combine(
                array_map(fn (DocumentVersion|PersonalFile $file): string => BackupArchive::FILES.$file->path, $files),
                array_map(fn (DocumentVersion|PersonalFile $file): string => Storage::disk(PrivateFiles::DISK)->path($file->path), $files),
            ));

            $names[] = basename($path);

            if ($remote !== null) {
                try {
                    $this->store->copy($remote, $path);
                    $this->markAsCopied($files);
                } finally {
                    unlink($path);
                }
            }
        }

        return $names;
    }

    /**
     * @return list<non-empty-list<DocumentVersion|PersonalFile>> files without a copy yet, in groups of a manageable size
     */
    private function batches(): array
    {
        $batches = [];
        $batch = [];
        $bytes = 0;

        foreach ([DocumentVersion::class, PersonalFile::class] as $model) {
            foreach ($model::query()->whereNull('backed_up_at')->orderBy('id')->lazyById(500) as $file) {
                if (! Storage::disk(PrivateFiles::DISK)->exists($file->path)) {
                    continue;
                }

                if ($batch !== [] && $bytes + $file->size > self::BYTES_PER_ARCHIVE) {
                    $batches[] = $batch;
                    [$batch, $bytes] = [[], 0];
                }

                $batch[] = $file;
                $bytes += $file->size;
            }
        }

        return $batch === [] ? $batches : [...$batches, $batch];
    }

    /**
     * @param  non-empty-list<DocumentVersion|PersonalFile>  $files
     */
    private function markAsCopied(array $files): void
    {
        $versions = array_filter($files, fn (DocumentVersion|PersonalFile $file): bool => $file instanceof DocumentVersion);
        $personal = array_filter($files, fn (DocumentVersion|PersonalFile $file): bool => $file instanceof PersonalFile);

        DocumentVersion::query()->whereKey(array_column($versions, 'id'))->update(['backed_up_at' => now()]);
        PersonalFile::query()->whereKey(array_column($personal, 'id'))->update(['backed_up_at' => now()]);
    }

    /**
     * @return array{created_at: string, version: string}
     */
    private function manifest(): array
    {
        return ['created_at' => now()->toIso8601String(), 'version' => AppVersion::current()];
    }
}
