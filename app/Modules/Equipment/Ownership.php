<?php

namespace App\Modules\Equipment;

enum Ownership: string
{
    case Owned = 'owned';
    case Rented = 'rented';

    public function label(): string
    {
        return match ($this) {
            self::Owned => 'Milik sendiri',
            self::Rented => 'Sewa',
        };
    }
}
