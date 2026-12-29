<?php

namespace App\Modules\Equipment\Queries;

use App\Core\Projects\Models\Project;
use App\Modules\Equipment\Models\EquipmentRate;
use Illuminate\Support\Carbon;

/**
 * The internal rate of owned equipment that applies on a date. A rate for the project wins over the
 * general rate.
 *
 * Check internal-prices.view before showing the result.
 */
final class EquipmentRates
{
    /**
     * @param  list<int>  $itemIds
     * @return array<int, EquipmentRate> by item, without items that have no rate
     */
    public function on(Carbon $date, array $itemIds, ?Project $project = null): array
    {
        $rates = EquipmentRate::query()
            ->whereIn('item_id', $itemIds)
            ->where('effective_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('project_id')->when($project, fn ($query) => $query->orWhere('project_id', $project->id)))
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get();

        // Later entries replace earlier ones, and those of the project come last.
        return $rates->sortBy(fn (EquipmentRate $rate): int => $rate->project_id === null ? 0 : 1)->keyBy('item_id')->all();
    }
}
