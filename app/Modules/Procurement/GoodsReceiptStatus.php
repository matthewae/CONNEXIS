<?php

namespace App\Modules\Procurement;

enum GoodsReceiptStatus: string
{
    /** Being checked. The goods are not in stock yet. */
    case Draft = 'draft';
    case Final = 'final';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Belum difinalkan',
            self::Final => 'Masuk stok',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'wait',
            self::Final => 'good',
            self::Cancelled => 'flat',
        };
    }
}
