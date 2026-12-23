<?php

namespace App\Modules\Procurement;

enum PurchaseOrderStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Rejected = 'rejected';
    case Approved = 'approved';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';

    /** Finished although not everything arrived. */
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Belum diajukan',
            self::Pending => 'Menunggu persetujuan',
            self::Rejected => 'Ditolak',
            self::Approved => 'Menunggu barang',
            self::PartiallyReceived => 'Diterima sebagian',
            self::Received => 'Sudah diterima',
            self::Closed => 'Ditutup',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'wait',
            self::Approved, self::PartiallyReceived, self::Received => 'good',
            self::Rejected => 'bad',
            self::Draft, self::Closed, self::Cancelled => 'flat',
        };
    }

    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Rejected;
    }

    /**
     * Whether the vendor still has to deliver something.
     */
    public function isReceivable(): bool
    {
        return $this === self::Approved || $this === self::PartiallyReceived;
    }

    /**
     * Whether the order was approved, so that it may be sent to the vendor.
     */
    public function isIssued(): bool
    {
        return in_array($this, [self::Approved, self::PartiallyReceived, self::Received, self::Closed], true);
    }

    /**
     * Statuses in which the ordered quantity no longer counts against the request, only what arrived.
     *
     * @return list<self>
     */
    public static function finished(): array
    {
        return [self::Closed, self::Cancelled];
    }
}
