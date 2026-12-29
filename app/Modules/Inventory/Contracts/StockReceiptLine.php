<?php

namespace App\Modules\Inventory\Contracts;

/**
 * Goods that enter a warehouse, in the base unit of the item, with the internal cost of the whole quantity.
 */
final readonly class StockReceiptLine
{
    public function __construct(
        public int $itemId,
        public string $quantity,
        public string $value,
    ) {}
}
