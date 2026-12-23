<?php

namespace App\Core\System;

/**
 * The release that is installed. The file is written when a release is built and does not exist during development.
 */
final class AppVersion
{
    public const FILE = 'VERSION';

    public static function current(): string
    {
        $file = base_path(self::FILE);

        return is_file($file) ? trim((string) file_get_contents($file)) : 'pengembangan';
    }
}
