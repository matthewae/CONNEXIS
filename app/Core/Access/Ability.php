<?php

namespace App\Core\Access;

enum Ability: string
{
    case View = 'view';
    case Manage = 'manage';
    case Approve = 'approve';
    case Export = 'export';

    public function label(): string
    {
        return match ($this) {
            self::View => 'Lihat',
            self::Manage => 'Kelola',
            self::Approve => 'Setujui',
            self::Export => 'Ekspor',
        };
    }
}
