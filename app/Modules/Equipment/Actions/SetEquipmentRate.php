<?php

namespace App\Modules\Equipment\Actions;

use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Models\EquipmentRate;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\Queries\EquipmentRates;
use App\Modules\Equipment\RateBasis;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SetEquipmentRate
{
    public function __construct(
        private readonly EquipmentAccess $access,
        private readonly EquipmentRates $rates,
        private readonly UsageCosts $costs,
    ) {}

    /**
     * Older rates stay as they are, and days that already have a cost keep it. Only days that waited for
     * a rate are calculated now.
     *
     * @return int days that were calculated
     */
    public function handle(User $actor, Item $item, string $rate, RateBasis $basis, Carbon $from, ?Project $project = null): int
    {
        $this->access->ensure($actor, EquipmentAccess::SET_PRICES, $project);

        if ($item->tracking !== ItemTracking::Unit || ! in_array($basis, RateBasis::forOwned(), true)) {
            throw new BusinessRuleViolation('Tarif internal hanya untuk alat yang dicatat per unit, dihitung per hari atau per jam.');
        }

        return DB::transaction(function () use ($actor, $item, $rate, $basis, $from, $project): int {
            // Nobody may record usage meanwhile, or a day would be calculated twice.
            EquipmentUnit::query()->where('item_id', $item->id)->orderBy('id')->lockForUpdate()->pluck('id');
            Item::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            $scope = ['item_id' => $item->id, 'project_id' => $project?->id, 'effective_from' => $from];
            $entry = EquipmentRate::query()->where($scope)->first() ?? new EquipmentRate($scope);
            $entry->fill(['rate' => $rate, 'rate_basis' => $basis, 'created_by' => $actor->id])->save();

            return $from->isAfter(today()) ? 0 : $this->priceWaitingDays($actor, $item, $from, $project);
        }, attempts: 3);
    }

    public function cancel(User $actor, EquipmentRate $rate): void
    {
        $this->access->ensure($actor, EquipmentAccess::SET_PRICES, $rate->loadMissing('project')->project);

        if (! $rate->isScheduled()) {
            throw new BusinessRuleViolation('Tarif yang sudah berlaku tidak bisa dihapus. Catat tarif baru sebagai gantinya.');
        }

        $rate->delete();
    }

    private function priceWaitingDays(User $actor, Item $item, Carbon $from, ?Project $project): int
    {
        $count = 0;
        $byDay = [];

        UsageCosts::missing()
            ->whereRelation('unit', 'item_id', $item->id)
            ->where('used_on', '>=', $from)
            ->when($project, fn (Builder $query) => $query->where('project_id', $project->id))
            ->with('unit.item', 'project')
            ->chunkById(200, function (Collection $usages) use ($actor, $item, &$count, &$byDay): void {
                /** @var EquipmentUsage $usage */
                foreach ($usages as $usage) {
                    $rate = $byDay["{$usage->project_id}-{$usage->used_on->toDateString()}"] ??= $this->rates->on($usage->used_on, [$item->id], $usage->project)[$item->id] ?? null;
                    $this->costs->refresh($actor, $usage, $rate);
                    $count += $usage->cost === null ? 0 : 1;
                }
            });

        return $count;
    }
}
