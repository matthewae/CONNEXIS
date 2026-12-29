<?php

namespace App\Modules\Equipment;

/**
 * What can be done with a unit now. Where it is, is stored separately as its project.
 */
enum UnitStatus: string
{
    case Available = 'available';
    case InUse = 'in_use';
    case InRepair = 'in_repair';
    case Lost = 'lost';
    case Disposed = 'disposed';
    case Returned = 'returned';

    /** Registered by mistake, or its receipt was cancelled. */
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Tersedia',
            self::InUse => 'Dipakai',
            self::InRepair => 'Diperbaiki',
            self::Lost => 'Hilang',
            self::Disposed => 'Dihapus',
            self::Returned => 'Kembali ke vendor',
            self::Cancelled => 'Batal dicatat',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Available, self::InUse => 'good',
            self::Lost => 'bad',
            self::InRepair, self::Disposed, self::Returned, self::Cancelled => 'flat',
        };
    }

    /**
     * Whether the company still has to look after the unit.
     */
    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    /**
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Available, self::InUse, self::InRepair, self::Lost];
    }
}
