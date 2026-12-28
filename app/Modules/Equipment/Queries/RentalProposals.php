<?php

namespace App\Modules\Equipment\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentRentalItem;
use App\Modules\Equipment\Models\EquipmentStay;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\RentalProposal;
use App\Modules\Equipment\RentalStatus;
use App\Modules\Equipment\UnitStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Counts the rent that is still to be recorded.
 *
 * A unit is rented from the day it arrives until the day it leaves, both included and whether it works
 * or not. A rate per hour counts the hours on the daily usage sheets instead.
 */
final class RentalProposals
{
    /**
     * @return array<int, RentalProposal> per line, without lines of which nothing has arrived
     */
    public function of(EquipmentRental $rental): array
    {
        $proposals = [];

        foreach ($rental->items()->with('item')->get() as $line) {
            $proposal = $this->for($line->setRelation('rental', $rental));

            if ($proposal !== null) {
                $proposals[$line->id] = $proposal;
            }
        }

        return $proposals;
    }

    /**
     * Rent of a project that somebody still has to record for the period of a report.
     *
     * @return list<RentalProposal>
     */
    public function dueIn(Project $project, ReportFilter $filter): array
    {
        $lines = EquipmentRentalItem::query()
            ->whereHas('rental', fn (Builder $query) => $query->whereBelongsTo($project)->where('status', RentalStatus::Running))
            ->whereHas('item', fn (Builder $items) => $filter->amongItems($items))
            ->with('rental', 'item')
            ->orderBy('id')
            ->get();
        $due = [];

        foreach ($lines as $line) {
            $proposal = $this->for($line);

            if ($proposal?->isDue() === true && $proposal->from->lte($filter->until) && $proposal->until->gte($filter->from)) {
                $due[] = $proposal;
            }
        }

        return $due;
    }

    /**
     * @param  ?Carbon  $until  the last day to count, or null for the latest possible one
     */
    public function for(EquipmentRentalItem $line, ?Carbon $until = null): ?RentalProposal
    {
        $units = EquipmentUnit::query()->where('equipment_rental_item_id', $line->id)->where('status', '!=', UnitStatus::Cancelled)->orderBy('id')->get(['id', 'code']);
        $stays = EquipmentStay::query()
            ->whereIn('equipment_unit_id', $units->modelKeys())
            ->where('project_id', $line->rental->project_id)
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();

        if ($stays->isEmpty()) {
            return null;
        }

        $from = $line->charged_until?->copy()->addDay() ?? $stays->min('starts_on')->copy();
        $until ??= $this->latest($line, $stays);
        $byUnit = $stays->groupBy('equipment_unit_id');
        $rows = array_values($units->map(fn (EquipmentUnit $unit): array => [
            'code' => $unit->code,
            'days' => EquipmentStay::days($byUnit->get($unit->id, collect()), $from, $until),
            'hours' => $line->rate_basis === RateBasis::Hour ? $this->hours($unit, $line, $from, $until) : '0',
        ])->filter(fn (array $row): bool => $row['days'] > 0)->all());

        return new RentalProposal($line, $from, $until, $this->quantity($line->rate_basis, $rows), $rows);
    }

    /**
     * Nothing is charged ahead, after the agreed period, or after the last unit left.
     *
     * @param  Collection<int, EquipmentStay>  $stays
     */
    private function latest(EquipmentRentalItem $line, Collection $stays): Carbon
    {
        $limits = [today(), $line->rental->ends_on->copy()];

        if ($stays->doesntContain(fn (EquipmentStay $stay): bool => $stay->ends_on === null)) {
            $limits[] = $stays->max('ends_on')->copy();
        }

        return min($limits);
    }

    private function hours(EquipmentUnit $unit, EquipmentRentalItem $line, Carbon $from, Carbon $until): string
    {
        return (string) BigDecimal::of((string) EquipmentUsage::query()
            ->where('equipment_unit_id', $unit->id)
            ->where('project_id', $line->rental->project_id)
            ->whereBetween('used_on', [$from, $until])
            ->sum('hours'))->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * @param  list<array{code: string, days: int, hours: string}>  $rows
     */
    private function quantity(RateBasis $basis, array $rows): string
    {
        $days = $basis->days();

        return (string) ($days === null
            ? BigDecimal::sum(BigDecimal::zero(), ...array_column($rows, 'hours'))->toScale(2, RoundingMode::HalfUp)
            : BigDecimal::of(array_sum(array_column($rows, 'days')))->dividedBy($days, 2, RoundingMode::HalfUp));
    }
}
