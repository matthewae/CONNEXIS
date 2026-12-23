<?php

namespace App\Core\Catalog;

enum ItemKind: string
{
    case MainMaterial = 'main_material';
    case SupportingMaterial = 'supporting_material';
    case Equipment = 'equipment';

    public function label(): string
    {
        return match ($this) {
            self::MainMaterial => 'Material utama',
            self::SupportingMaterial => 'Material pendukung',
            self::Equipment => 'Alat',
        };
    }

    public function codePrefix(): string
    {
        return $this === self::Equipment ? 'ALT' : 'MAT';
    }
}
