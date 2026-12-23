<?php

namespace App\Modules\Workforce;

enum AttendanceStatus: string
{
    case Present = 'present';
    case HalfDay = 'half_day';
    case Leave = 'leave';
    case Sick = 'sick';
    case Absent = 'absent';

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Hadir',
            self::HalfDay => 'Setengah hari',
            self::Leave => 'Izin',
            self::Sick => 'Sakit',
            self::Absent => 'Alpa',
        };
    }

    /**
     * For narrow tables. A legend explains the letters.
     */
    public function mark(): string
    {
        return match ($this) {
            self::Present => 'H',
            self::HalfDay => '½',
            self::Leave => 'I',
            self::Sick => 'S',
            self::Absent => 'A',
        };
    }

    /**
     * The part of a daily wage that this day earns.
     */
    public function dayFraction(): string
    {
        return match ($this) {
            self::Present => '1.00',
            self::HalfDay => '0.50',
            self::Leave, self::Sick, self::Absent => '0.00',
        };
    }

    /**
     * Colour of the tag. Yellow is left out, because it marks things that wait for someone.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Present, self::HalfDay => 'good',
            self::Leave, self::Sick => 'flat',
            self::Absent => 'bad',
        };
    }

    public function isAtWork(): bool
    {
        return $this === self::Present || $this === self::HalfDay;
    }
}
