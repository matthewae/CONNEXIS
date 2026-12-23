<?php

namespace App\Core\Backup;

use App\Core\Support\BusinessRuleViolation;
use ZipArchive;

/**
 * A zip file with the database, documents, or both. It is encrypted when a password is set.
 */
final class BackupArchive
{
    public const DATABASE = 'database.sql';

    public const MANIFEST = 'manifest.json';

    /** Documents keep the path they have on the private disk, below this folder. */
    public const FILES = 'berkas/';

    private function __construct(private readonly ZipArchive $zip, private readonly ?string $password) {}

    /**
     * @param  array<string, mixed>  $manifest
     * @param  array<string, string>  $files  name in the archive => path on this server
     */
    public static function create(string $path, ?string $password, array $manifest, array $files): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new BusinessRuleViolation('Arsip cadangan tidak bisa dibuat. Periksa izin tulis folder storage.');
        }

        $zip->addFromString(self::MANIFEST, (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        foreach ($files as $name => $file) {
            $zip->addFile($file, $name);

            // Photos and PDF files are compressed already.
            if (str_starts_with($name, self::FILES)) {
                $zip->setCompressionName($name, ZipArchive::CM_STORE);
            }
        }

        if ($password !== null) {
            foreach ([self::MANIFEST, ...array_keys($files)] as $name) {
                if (! $zip->setEncryptionName($name, ZipArchive::EM_AES_256, $password)) {
                    $zip->unchangeAll();
                    $zip->close();

                    throw new BusinessRuleViolation('Server ini tidak mendukung arsip berkata sandi. Minta hosting mengaktifkan ekstensi zip yang lebih baru.');
                }
            }
        }

        if (! $zip->close()) {
            throw new BusinessRuleViolation('Arsip cadangan tidak bisa ditulis. Ruang penyimpanan mungkin penuh.');
        }
    }

    public static function open(string $path, ?string $password): self
    {
        $zip = new ZipArchive;

        if (! is_file($path) || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new BusinessRuleViolation('Arsip tidak ditemukan atau rusak.');
        }

        if ($password !== null) {
            $zip->setPassword($password);
        }

        $archive = new self($zip, $password);
        $archive->manifest();

        return $archive;
    }

    /**
     * @return array{created_at: string, version: string, driver: string, tables?: array<string, int>}
     */
    public function manifest(): array
    {
        $content = @$this->zip->getFromName(self::MANIFEST);
        $manifest = is_string($content) ? json_decode($content, true) : null;

        if (! is_array($manifest)) {
            throw new BusinessRuleViolation($this->password === null
                ? 'Arsip ini berkata sandi. Isi BACKUP_PASSWORD di berkas .env.'
                : 'Kata sandi cadangan tidak cocok, atau arsip ini bukan cadangan CONNEXIS.');
        }

        return $manifest;
    }

    public function hasDatabase(): bool
    {
        return $this->zip->locateName(self::DATABASE) !== false;
    }

    /**
     * @return list<string> names in the archive
     */
    public function files(): array
    {
        $names = [];

        for ($index = 0; $index < $this->zip->numFiles; $index++) {
            $name = (string) $this->zip->getNameIndex($index);

            if (str_starts_with($name, self::FILES)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Copy one entry to a file. The checksum in the archive is verified along the way.
     */
    public function extract(string $name, string $target): void
    {
        $source = $this->zip->getStream($name);
        $file = fopen($target, 'wb');

        if ($source === false || $file === false) {
            throw new BusinessRuleViolation("{$name} tidak bisa dibaca dari arsip.");
        }

        $size = $this->zip->statName($name)['size'] ?? -1;
        $copied = stream_copy_to_stream($source, $file);
        fclose($source);

        if (! fclose($file) || $copied !== $size) {
            throw new BusinessRuleViolation("{$name} tidak lengkap. Arsip rusak atau ruang penyimpanan penuh.");
        }
    }
}
