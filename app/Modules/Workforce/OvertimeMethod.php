<?php

namespace App\Modules\Workforce;

enum OvertimeMethod: string
{
    case Random = 'random';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Random => 'Undian',
            self::Manual => 'Dipilih langsung',
        };
    }
}
