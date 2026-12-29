<?php

namespace App\Modules\Procurement;

enum PurchaseOrderType: string
{
    case Order = 'order';

    /** Paid in cash at a shop. The purchase and the receipt are recorded together. */
    case Direct = 'direct';

    public function label(): string
    {
        return match ($this) {
            self::Order => 'PO ke vendor',
            self::Direct => 'Beli tunai',
        };
    }

    /**
     * Document type in the number.
     */
    public function numberCode(): string
    {
        return match ($this) {
            self::Order => 'PO',
            self::Direct => 'BT',
        };
    }
}
