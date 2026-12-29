<?php

namespace App\Modules\Equipment\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Equipment\Models\EquipmentStay;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\UnitStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * How every unit spent its days in a project: worked, idle, broken, or not filled in. For the company only,
 * because it shows owners and idle days.
 */
final class UnitRecap
{
    public function __construct(private readonly DailyUsage $usage) {}

    public function count(Project $project, ReportFilter $filter): int
    {
        return $this->units($project, $filter)->count();
    }

    /**
     * @return Collection<int, array{unit: EquipmentUnit, onSite: int, days: float, hours: float, idle: int, broken: int, missing: int}>
     */
    public function rows(Project $project, ReportFilter $filter): Collection
    {
        $until = min($filter->until, today()->toImmutable());
        $usage = $this->usage->perUnit($project, $filter)->get()->keyBy('equipment_unit_id');

        return $this->units($project, $filter)
            ->with([
                'item', 'rentalItem.rental.vendor',
                'stays' => fn ($query) => $query->whereBelongsTo($project)->orderBy('starts_on')->orderBy('id'),
            ])
            ->get()
            ->sortBy(fn (EquipmentUnit $unit): string => "{$unit->item->name} {$unit->code}")
            ->values()
            ->toBase()
            ->map(function (EquipmentUnit $unit) use ($filter, $until, $usage): array {
                $own = $usage->get($unit->id);
                $onSite = EquipmentStay::days($unit->stays, $filter->from, $until);

                return [
                    'unit' => $unit,
                    'onSite' => $onSite,
                    'days' => (float) ($own->days ?? 0),
                    'hours' => (float) ($own->hours ?? 0),
                    'idle' => (int) ($own->idle ?? 0),
                    'broken' => (int) ($own->broken ?? 0),
                    'missing' => max(0, $onSite - (int) ($own->recorded ?? 0)),
                ];
            });
    }

    /**
     * @return Builder<EquipmentUnit>
     */
    private function units(Project $project, ReportFilter $filter): Builder
    {
        return EquipmentUnit::query()
            ->where('status', '!=', UnitStatus::Cancelled)
            ->whereHas('stays', fn (Builder $query) => EquipmentStay::overlapping($query->whereBelongsTo($project), $filter->from, $filter->until))
            ->whereHas('item', fn (Builder $items) => $filter->amongItems($items));
    }
}
