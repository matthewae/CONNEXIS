<?php

namespace App\Modules\Equipment\Actions;

use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentRentalItem;
use App\Modules\Equipment\Models\EquipmentUnit;
use Illuminate\Database\Eloquent\Collection;

/**
 * Makes people who change the same units wait for each other.
 *
 * Rent is counted from where units were and how many hours they worked, so the rentals of the units are
 * locked as well. Relations are read after the locks, because a database keeps showing a transaction
 * what it saw at its first ordinary read. Always lock in this order: units, rentals, then the rest.
 */
final class UnitLock
{
    /**
     * @param  list<int>  $ids
     * @return Collection<int, EquipmentUnit>
     */
    public function handle(array $ids): Collection
    {
        $units = EquipmentUnit::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
        $lineIds = $units->pluck('equipment_rental_item_id')->filter()->unique()->values();

        if ($lineIds->isNotEmpty()) {
            EquipmentRental::query()
                ->whereIn('id', EquipmentRentalItem::query()->whereKey($lineIds)->select('equipment_rental_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }

        return $units->load('item', 'rentalItem.rental');
    }
}
