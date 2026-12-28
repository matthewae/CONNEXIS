<?php

namespace App\Modules\Equipment\Queries;

use App\Core\Projects\Models\Project;
use App\Modules\Equipment\Models\EquipmentMovementItem;
use App\Modules\Equipment\Models\EquipmentStay;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\RateBasis;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Which units were in a project on a day, and what they did.
 */
final class UsageSheet
{
    public function __construct(private readonly EquipmentRates $rates) {}

    /**
     * @return Collection<int, EquipmentUnit>
     */
    public function units(Project $project, Carbon $from, ?Carbon $until = null): Collection
    {
        return EquipmentUnit::query()
            ->whereHas('stays', fn (Builder $query) => $query->whereBelongsTo($project)->tap(fn (Builder $query) => EquipmentStay::overlapping($query, $from, $until ?? $from)))
            ->with('item', 'rentalItem')
            ->get()
            ->sortBy(fn (EquipmentUnit $unit): string => "{$unit->item->name} {$unit->code}")
            ->values();
    }

    /**
     * @return Collection<int, EquipmentUsage>
     */
    public function usages(Project $project, Carbon $from, ?Carbon $until = null): Collection
    {
        return EquipmentUsage::query()
            ->whereBelongsTo($project)
            ->whereBetween('used_on', [$from, $until ?? $from])
            ->with('unit.item')
            ->orderBy('used_on')
            ->orderBy('id')
            ->get();
    }

    /**
     * Units that are paid by the hour, so that a day without hours cannot be calculated.
     *
     * @param  Collection<int, EquipmentUnit>  $units
     * @return array<int, true> by unit
     */
    public function paidByHour(Project $project, Carbon $date, Collection $units): array
    {
        $rates = $this->rates->on($date, array_values($units->where('ownership', Ownership::Owned)->pluck('item_id')->unique()->all()), $project);
        $byHour = [];

        foreach ($units as $unit) {
            $basis = $unit->ownership === Ownership::Owned ? ($rates[$unit->item_id] ?? null)?->rate_basis : $unit->rentalItem?->rate_basis;

            if ($basis === RateBasis::Hour) {
                $byHour[$unit->id] = true;
            }
        }

        return $byHour;
    }

    /**
     * Units that were away for repair the whole day. On the day on which they left or came back they may
     * still have worked.
     *
     * @param  list<int>  $unitIds
     * @return array<int, true> by unit
     */
    public function inRepair(Carbon $date, array $unitIds): array
    {
        $latest = EquipmentMovementItem::query()
            ->join('equipment_movements', 'equipment_movements.id', '=', 'equipment_movement_items.equipment_movement_id')
            ->whereIn('equipment_movement_items.equipment_unit_id', $unitIds)
            ->whereNull('equipment_movements.cancelled_at')
            ->where('equipment_movements.moved_on', '<=', $date)
            ->orderBy('equipment_movements.moved_on')
            ->orderBy('equipment_movements.id')
            ->toBase()
            ->get(['equipment_movement_items.equipment_unit_id', 'equipment_movements.type', 'equipment_movements.moved_on'])
            ->keyBy('equipment_unit_id');

        return array_fill_keys(
            $latest->filter(fn (object $movement): bool => $movement->type === MovementType::Repair->value && $date->isAfter($movement->moved_on))->keys()->all(),
            true,
        );
    }

    /**
     * Whether equipment is there of which nobody has recorded that day what it did.
     */
    public function missing(Project $project, Carbon $date): int
    {
        return EquipmentUnit::query()
            ->whereHas('stays', fn (Builder $query) => $query->whereBelongsTo($project)->tap(fn (Builder $query) => EquipmentStay::overlapping($query, $date, $date)))
            ->whereDoesntHave('usages', fn (Builder $query) => $query->whereBelongsTo($project)->where('used_on', $date))
            ->count();
    }
}
