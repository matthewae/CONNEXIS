<?php

namespace App\Modules\Equipment;

enum UsageState: string
{
    case Used = 'used';
    case HalfDay = 'half_day';
    case Idle = 'idle';
    case Broken = 'broken';

    public function label(): string
    {
        return match ($this) {
            self::Used => 'Dipakai',
            self::HalfDay => 'Setengah hari',
            self::Idle => 'Menganggur',
            self::Broken => 'Rusak',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Used, self::HalfDay => 'good',
            self::Idle => 'flat',
            self::Broken => 'bad',
        };
    }

    /**
     * How much of a working day the unit worked.
     */
    public function days(): string
    {
        return match ($this) {
            self::Used => '1',
            self::HalfDay => '0.5',
            self::Idle, self::Broken => '0',
        };
    }

    public function isWorking(): bool
    {
        return $this === self::Used || $this === self::HalfDay;
    }

    /**
     * @return list<self>
     */
    public static function working(): array
    {
        return [self::Used, self::HalfDay];
    }
}
