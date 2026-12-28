<?php

namespace App\Modules\Equipment\Actions;

use App\Core\Costing\CostLine;
use App\Core\Costing\CostRecorder;
use App\Models\User;
use App\Modules\Equipment\CostLabel;
use App\Modules\Equipment\EquipmentModule;
use App\Modules\Equipment\Models\EquipmentRate;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\UsageState;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;

/**
 * Gives the use of owned equipment its internal cost. Rented equipment costs its rent instead, which
 * runs whether it works or not. Call it inside a transaction.
 */
final class UsageCosts
{
    public function __construct(private readonly CostRecorder $costs) {}

    /**
     * Working days of owned units that nobody could calculate yet, because a rate or hours are missing.
     *
     * @return Builder<EquipmentUsage>
     */
    public static function missing(): Builder
    {
        return EquipmentUsage::query()
            ->whereNull('cost')
            ->whereIn('state', UsageState::working())
            ->whereRelation('unit', 'ownership', Ownership::Owned);
    }

    /**
     * Record the cost again after the usage changed. A day that already had a rate keeps it.
     */
    public function refresh(User $actor, EquipmentUsage $usage, ?EquipmentRate $rate): void
    {
        $usage->loadMissing('unit.item', 'project');

        if ($usage->unit->ownership !== Ownership::Owned) {
            return;
        }

        $this->costs->reverse($actor, $usage, $usage->used_on);
        $price = $usage->rate ?? $rate?->rate;
        $basis = $usage->rate_basis ?? $rate?->rate_basis;

        if ($price === null || $basis === null || ! $usage->state->isWorking() || ($basis === RateBasis::Hour && $usage->hours === null)) {
            $usage->update(['cost' => null]);

            return;
        }

        $quantity = $basis === RateBasis::Hour ? (string) $usage->hours : $usage->state->days();
        $cost = (string) BigDecimal::of($price)->multipliedBy($quantity)->toScale(2, RoundingMode::HalfUp);
        $usage->update(['rate' => $price, 'rate_basis' => $basis, 'cost' => $cost]);
        $this->costs->record($actor, $usage->project, EquipmentModule::KEY, $usage, $usage->used_on, [
            new CostLine(CostLabel::of($usage->unit->item->name, $basis->noun()), $quantity, $cost, $usage->unit->item_id),
        ]);
    }

    public function remove(User $actor, EquipmentUsage $usage): void
    {
        $this->costs->reverse($actor, $usage, $usage->used_on);
    }
}
