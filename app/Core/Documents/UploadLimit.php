<?php

namespace App\Core\Documents;

use App\Core\Settings\Settings;

/**
 * The largest file that can really be uploaded: the company setting, or the server when it allows less.
 */
final class UploadLimit
{
    public function __construct(private readonly Settings $settings) {}

    public function bytes(): int
    {
        return min($this->settings->get('documents.max_size') * 1024 * 1024, self::serverBytes());
    }

    /**
     * What PHP on this server accepts. Zero in the PHP configuration means no limit.
     */
    public static function serverBytes(): int
    {
        $limits = array_filter([
            ini_parse_quantity((string) ini_get('upload_max_filesize')),
            // The request around the file needs some room of its own.
            ini_parse_quantity((string) ini_get('post_max_size')) - 64 * 1024,
        ], fn (int $bytes): bool => $bytes > 0);

        return min([PHP_INT_MAX, ...$limits]);
    }

    public function kilobytes(): int
    {
        return intdiv($this->bytes(), 1024);
    }
}
