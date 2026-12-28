<?php

namespace App\Modules\Procurement;

enum RequisitionStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Rejected = 'rejected';
    case Approved = 'approved';
    case Purchasing = 'purchasing';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Belum diajukan',
            self::Pending => 'Menunggu persetujuan',
            self::Rejected => 'Ditolak',
            self::Approved => 'Disetujui, belum dipesan',
            self::Purchasing => 'Sedang dipenuhi',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'wait',
            self::Approved, self::Purchasing, self::Completed => 'good',
            self::Rejected => 'bad',
            self::Draft, self::Cancelled => 'flat',
        };
    }

    /**
     * Whether the content may still be changed and submitted.
     */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Rejected;
    }

    /**
     * Whether goods may be bought for it.
     */
    public function isPurchasable(): bool
    {
        return $this === self::Approved || $this === self::Purchasing;
    }
}
