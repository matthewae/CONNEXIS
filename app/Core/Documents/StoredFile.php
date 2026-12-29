<?php

namespace App\Core\Documents;

/**
 * An upload that has just been placed on the private disk.
 */
final readonly class StoredFile
{
    /**
     * @param  string  $path  place on the private disk, never shown to users
     * @param  string  $checksum  SHA-256 of the readable content
     */
    public function __construct(
        public string $path,
        public string $originalName,
        public DocumentFileType $type,
        public int $size,
        public string $checksum,
    ) {}
}
