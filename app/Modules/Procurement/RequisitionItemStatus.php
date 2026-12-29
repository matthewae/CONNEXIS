<?php

namespace App\Modules\Procurement;

enum RequisitionItemStatus: string
{
    case Open = 'open';
    case Fulfilled = 'fulfilled';

    /** Somebody decided that the rest is no longer needed. */
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Belum lengkap',
            self::Fulfilled => 'Sudah diterima',
            self::Closed => 'Ditutup',
        };
    }
}
