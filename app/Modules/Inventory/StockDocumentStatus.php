<?php

namespace App\Modules\Inventory;

enum StockDocumentStatus: string
{
    /** An adjustment that waits for approval. The stock has not changed yet. */
    case Pending = 'pending';
    case Rejected = 'rejected';
    case Recorded = 'recorded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu persetujuan',
            self::Rejected => 'Ditolak',
            self::Recorded => 'Tercatat',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'wait',
            self::Recorded => 'good',
            self::Rejected => 'bad',
            self::Cancelled => 'flat',
        };
    }
}
