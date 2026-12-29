<?php

namespace App\Modules\Equipment;

enum RateBasis: string
{
    case Hour = 'hour';
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';

    public function label(): string
    {
        return match ($this) {
            self::Hour => 'Per jam',
            self::Day => 'Per hari',
            self::Week => 'Per minggu',
            self::Month => 'Per bulan',
        };
    }

    public function noun(): string
    {
        return match ($this) {
            self::Hour => 'jam',
            self::Day => 'hari',
            self::Week => 'minggu',
            self::Month => 'bulan',
        };
    }

    /**
     * Calendar days in one period, or null when time is counted by the meter of the machine.
     */
    public function days(): ?int
    {
        return match ($this) {
            self::Hour => null,
            self::Day => 1,
            self::Week => 7,
            self::Month => 30,
        };
    }

    /**
     * Owned equipment is charged for the time it works, so longer periods make no sense there.
     *
     * @return non-empty-list<self>
     */
    public static function forOwned(): array
    {
        return [self::Day, self::Hour];
    }
}
