<?php

namespace App\Modules\Inventory\Contracts;

/**
 * Which part of the stock book to read. The remaining stock always counts everything that happened
 * before the first date as well.
 */
final readonly class LedgerFilter
{
    /**
     * @param  list<int>  $warehouseIds
     * @param  string|null  $from  first date, as Y-m-d
     * @param  string|null  $until  last date, as Y-m-d
     */
    public function __construct(
        public array $warehouseIds,
        public ?string $from = null,
        public ?string $until = null,
        public string $search = '',
        public ?int $categoryId = null,
        public ?int $itemId = null,
    ) {}
}
