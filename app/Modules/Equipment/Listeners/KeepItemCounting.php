<?php

namespace App\Modules\Equipment\Listeners;

use App\Core\Catalog\Events\ItemCountingChanging;
use App\Modules\Equipment\Models\EquipmentRate;
use App\Modules\Equipment\Models\EquipmentRentalItem;
use App\Modules\Equipment\Models\EquipmentUnit;

final class KeepItemCounting
{
    public function handle(ItemCountingChanging $event): void
    {
        foreach ([EquipmentUnit::class, EquipmentRentalItem::class, EquipmentRate::class] as $model) {
            if ($model::query()->where('item_id', $event->item->id)->exists()) {
                throw ItemCountingChanging::refusal();
            }
        }
    }
}
