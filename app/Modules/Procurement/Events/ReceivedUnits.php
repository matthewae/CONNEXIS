<?php

namespace App\Modules\Procurement\Events;

/**
 * One line of a delivery whose goods are followed one by one instead of by quantity.
 */
final readonly class ReceivedUnits
{
    /**
     * @param  string  $quantity  in the base unit of the item
     * @param  string  $totalCost  internal cost of the whole line
     */
    public function __construct(
        public int $receiptItemId,
        public int $itemId,
        public string $quantity,
        public string $totalCost,
    ) {}
}
