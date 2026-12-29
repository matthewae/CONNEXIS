<?php

namespace App\Core\Backup;

use Illuminate\Support\Carbon;

/**
 * A backup that is kept on this server.
 */
final readonly class BackupFile
{
    public function __construct(
        public string $name,
        public int $size,
        public Carbon $createdAt,
    ) {}

    public function hasDatabase(): bool
    {
        return str_starts_with($this->name, BackupStore::DATABASE_PREFIX);
    }
}
