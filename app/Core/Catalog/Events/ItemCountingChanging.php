<?php

namespace App\Core\Catalog\Events;

use App\Core\Catalog\Models\Item;
use App\Core\Support\BusinessRuleViolation;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Someone wants to change the base unit of an item or the way it is counted.
 *
 * A module that already recorded quantities of the item refuses by throwing a BusinessRuleViolation
 * from its listener. Otherwise 10 bags would silently become 10 kilograms.
 */
final class ItemCountingChanging
{
    use Dispatchable;

    public function __construct(public readonly Item $item) {}

    /**
     * One message for every module, so that the user reads the same advice everywhere.
     */
    public static function refusal(): BusinessRuleViolation
    {
        return new BusinessRuleViolation('Satuan dasar dan cara mencatat tidak bisa diganti karena barang ini sudah dipakai di transaksi. Buat barang baru dengan satuan yang benar.');
    }
}
