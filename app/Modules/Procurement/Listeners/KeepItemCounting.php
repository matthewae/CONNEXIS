<?php

namespace App\Modules\Procurement\Listeners;

use App\Core\Catalog\Events\ItemCountingChanging;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use App\Modules\Procurement\Models\RequisitionItem;

final class KeepItemCounting
{
    public function handle(ItemCountingChanging $event): void
    {
        $itemId = $event->item->id;

        if (RequisitionItem::query()->where('item_id', $itemId)->exists() || PurchaseOrderItem::query()->where('item_id', $itemId)->exists()) {
            throw ItemCountingChanging::refusal();
        }
    }
}
