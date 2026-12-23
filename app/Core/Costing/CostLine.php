<?php

namespace App\Core\Costing;

/**
 * One cost to record. Quantity and total are negative when the line takes back an earlier cost.
 */
final readonly class CostLine
{
    public function __construct(
        public string $description,
        public string $quantity,
        public string $totalCost,
        public ?int $itemId = null,
        public bool $isChargeable = true,
        public ?int $reversesId = null,
    ) {}
}
