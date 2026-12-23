<?php

namespace App\Modules\Inventory\Queries;

use App\Core\Catalog\ItemOptions;
use App\Core\Catalog\ItemTracking;
use App\Core\Support\IndonesianNumber;
use App\Modules\Inventory\Models\StockBalance;

/**
 * Items for the item picker, each with its stock per warehouse. It never contains prices.
 */
final class StockOptions
{
    public function __construct(private readonly ItemOptions $catalog) {}

    /**
     * @param  list<int>  $warehouseIds
     * @param  bool  $onlyInStock  leave out items that are in none of these warehouses
     * @return list<array<string, mixed>> the catalog option with "stock", a readable quantity per warehouse id
     */
    public function in(array $warehouseIds, bool $onlyInStock): array
    {
        $stock = [];
        $balances = StockBalance::query()
            ->whereIn('warehouse_id', $warehouseIds)
            ->where('quantity', '>', 0)
            ->with('item.unit')
            ->get();

        foreach ($balances as $balance) {
            $stock[$balance->item_id][$balance->warehouse_id] = IndonesianNumber::format($balance->quantity)." {$balance->item->unit->symbol}";
        }

        $options = $onlyInStock
            ? collect($this->catalog->only(array_keys($stock)))->sortBy('name')->values()->all()
            : $this->catalog->all(tracking: ItemTracking::Quantity);

        return array_map(fn (array $option): array => [...$option, 'stock' => (object) ($stock[$option['id']] ?? [])], $options);
    }
}
