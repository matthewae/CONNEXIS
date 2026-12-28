<?php

namespace App\Modules\Equipment;

enum UnitCondition: string
{
    case Good = 'good';
    case LightDamage = 'light_damage';
    case HeavyDamage = 'heavy_damage';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Baik',
            self::LightDamage => 'Rusak ringan',
            self::HeavyDamage => 'Rusak berat',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Good => 'good',
            self::LightDamage => 'flat',
            self::HeavyDamage => 'bad',
        };
    }
}
