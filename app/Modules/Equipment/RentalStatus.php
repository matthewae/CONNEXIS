<?php

namespace App\Modules\Equipment;

enum RentalStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Rejected = 'rejected';
    case Approved = 'approved';
    case Running = 'running';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Belum diajukan',
            self::Pending => 'Menunggu persetujuan',
            self::Rejected => 'Ditolak',
            self::Approved => 'Menunggu alat datang',
            self::Running => 'Berjalan',
            self::Closed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'wait',
            self::Approved, self::Running, self::Closed => 'good',
            self::Rejected => 'bad',
            self::Draft, self::Cancelled => 'flat',
        };
    }

    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Rejected;
    }

    /**
     * Whether the rental was approved and has not ended, so that units may arrive and costs run.
     */
    public function isOpen(): bool
    {
        return $this === self::Approved || $this === self::Running;
    }

    public function isIssued(): bool
    {
        return $this->isOpen() || $this === self::Closed;
    }
}
