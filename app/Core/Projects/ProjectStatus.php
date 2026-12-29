<?php

namespace App\Core\Projects;

enum ProjectStatus: string
{
    case Planned = 'planned';
    case Active = 'active';
    case OnHold = 'on_hold';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Persiapan',
            self::Active => 'Berjalan',
            self::OnHold => 'Ditunda',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    /**
     * Projects that still need attention from the team.
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::Planned, self::Active, self::OnHold], true);
    }

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status): bool => $status->isOpen()));
    }
}
