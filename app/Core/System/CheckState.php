<?php

namespace App\Core\System;

enum CheckState: int
{
    case Bad = 0;
    case Warning = 1;
    case Good = 2;

    public function label(): string
    {
        return match ($this) {
            self::Bad => 'Bermasalah',
            self::Warning => 'Perlu diperiksa',
            self::Good => 'Baik',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Bad => 'bad',
            self::Warning => 'wait',
            self::Good => 'good',
        };
    }
}
