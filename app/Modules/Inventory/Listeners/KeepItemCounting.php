<?php

namespace App\Modules\Inventory\Listeners;

use App\Core\Catalog\Events\ItemCountingChanging;
use App\Modules\Inventory\Models\StockDocumentItem;
use App\Modules\Inventory\Models\StockMovement;

/**
 * Stock is counted in the base unit of the item. Another unit would change the meaning of the book.
 */
final class KeepItemCounting
{
    public function handle(ItemCountingChanging $event): void
    {
        $itemId = $event->item->id;

        if (StockMovement::query()->where('item_id', $itemId)->exists() || StockDocumentItem::query()->where('item_id', $itemId)->exists()) {
            throw ItemCountingChanging::refusal();
        }
    }
}
