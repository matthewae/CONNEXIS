<?php

namespace App\Modules\Inventory;

use App\Modules\Inventory\Contracts\MovementType;
use Brick\Math\BigDecimal;

/**
 * One movement to write.
 */
final readonly class StockChange
{
    /**
     * @param  BigDecimal  $quantity  in the base unit, positive for goods that enter
     * @param  BigDecimal|null  $value  internal cost of the whole quantity; without it, goods that leave take the average cost
     */
    public function __construct(
        public int $warehouseId,
        public int $itemId,
        public MovementType $type,
        public BigDecimal $quantity,
        public ?BigDecimal $value = null,
        public ?string $description = null,
        public ?int $vendorId = null,
        public ?int $reversesId = null,
    ) {}
}
