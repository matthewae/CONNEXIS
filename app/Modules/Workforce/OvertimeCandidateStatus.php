<?php

namespace App\Modules\Workforce;

/**
 * Where someone stands who could join one overtime assignment.
 */
enum OvertimeCandidateStatus: string
{
    /** Was in the draw, and takes the place of someone who does not join. */
    case Reserve = 'reserve';
    case Selected = 'selected';
    case Accepted = 'accepted';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Reserve => 'Cadangan',
            self::Selected => 'Belum ditanya',
            self::Accepted => 'Bersedia',
            self::Declined => 'Tidak ikut',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Accepted => 'good',
            self::Reserve, self::Selected, self::Declined => 'flat',
        };
    }

    /**
     * The people who work the overtime, or who are asked to.
     *
     * @return list<self>
     */
    public static function joining(): array
    {
        return [self::Selected, self::Accepted];
    }
}
