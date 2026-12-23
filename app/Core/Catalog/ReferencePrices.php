<?php

namespace App\Core\Catalog;

use App\Core\Catalog\Models\ItemPrice;
use App\Core\Projects\Models\Project;
use DateTimeInterface;

/**
 * The internal purchase price per base unit that applies on a date. A price of the project wins over
 * a general price, and a price without a vendor wins over the price of one vendor.
 *
 * Check internal-prices.view before passing the result to a screen.
 */
final class ReferencePrices
{
    /**
     * @param  list<int>  $itemIds
     * @return array<int, string> per item, without items that have no price
     */
    public function for(array $itemIds, Project $project, DateTimeInterface $on): array
    {
        return ItemPrice::query()
            ->whereIn('item_id', $itemIds)
            ->where(fn ($query) => $query->whereNull('project_id')->orWhere('project_id', $project->id))
            ->whereDate('effective_from', '<=', $on)
            ->get()
            ->sortBy([
                fn (ItemPrice $a, ItemPrice $b): int => ($a->project_id === null) <=> ($b->project_id === null),
                fn (ItemPrice $a, ItemPrice $b): int => ($a->vendor_id !== null) <=> ($b->vendor_id !== null),
                ['effective_from', 'desc'],
                ['id', 'desc'],
            ])
            ->unique('item_id')
            ->mapWithKeys(fn (ItemPrice $price): array => [$price->item_id => $price->price])
            ->all();
    }
}
