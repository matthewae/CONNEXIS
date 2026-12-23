<?php

namespace App\Core\Backup\Actions;

use App\Core\Backup\BackupArchive;
use App\Core\Documents\DocumentFiles;
use Illuminate\Support\Facades\Storage;

/**
 * Puts documents from a backup back on the private disk. A file that still exists is left alone.
 */
final class RestoreFiles
{
    /**
     * @return int number of files that were put back
     */
    public function handle(BackupArchive $archive): int
    {
        $disk = Storage::disk(DocumentFiles::DISK);
        $restored = 0;

        foreach ($archive->files() as $name) {
            $path = substr($name, strlen(BackupArchive::FILES));

            // Only the folder that backups are made from, so an archive can never write anywhere else.
            if (! str_starts_with($path, DocumentFiles::FOLDER.'/') || str_contains($path, '..') || $disk->exists($path)) {
                continue;
            }

            $disk->makeDirectory(dirname($path));
            $archive->extract($name, $disk->path($path));
            $restored++;
        }

        return $restored;
    }
}
