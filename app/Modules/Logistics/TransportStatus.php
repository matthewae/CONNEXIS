<?php

namespace App\Modules\Logistics;

enum TransportStatus: string
{
    case Requested = 'requested';
    case Draft = 'draft';
    case Pending = 'pending';
    case Rejected = 'rejected';
    case Approved = 'approved';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Menunggu tarif',
            self::Draft => 'Belum diajukan',
            self::Pending => 'Menunggu persetujuan',
            self::Rejected => 'Ditolak',
            self::Approved => 'Siap diangkut',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Requested, self::Pending => 'wait',
            self::Approved, self::Completed => 'good',
            self::Rejected => 'bad',
            self::Draft, self::Cancelled => 'flat',
        };
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Requested, self::Draft, self::Rejected], true);
    }

    /**
     * Whether the order was approved, so that it can be printed and paid.
     */
    public function isIssued(): bool
    {
        return $this === self::Approved || $this === self::Completed;
    }
}
