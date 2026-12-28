<?php

namespace App\Modules\Equipment;

use App\Core\Costing\CostLabel;
use App\Core\Costing\CostSource;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Equipment\Actions\UsageCosts;
use App\Modules\Equipment\Queries\RentalProposals;
use Illuminate\Database\Eloquent\Builder;

final class EquipmentCostSource implements CostSource
{
    public function __construct(private readonly RentalProposals $proposals) {}

    public function label(string $description): array
    {
        return CostLabel::split($description);
    }

    /**
     * Rent is recorded per period. The words do not say so, because a client may not know what is rented.
     */
    public function timing(): string
    {
        return 'Alat yang dihitung per periode masuk pada hari terakhir periodenya.';
    }

    /**
     * Days without a rate and rent that nobody recorded have no cost yet, so no client price either.
     */
    public function gaps(Project $project, ReportFilter $filter): array
    {
        $days = $this->countDaysWithoutRate($project, $filter);

        return [
            ...$days === 0 ? [] : ["Ada {$days} hari pakai alat yang belum punya tarif internal. Atur tarifnya dulu di Daftar alat."],
            ...array_map(
                fn (RentalProposal $rent): string => "Biaya sewa {$rent->line->item->name} belum dicatat untuk periode ini. Catat dulu di {$rent->line->rental->number}.",
                $this->proposals->dueIn($project, $filter),
            ),
        ];
    }

    public function countDaysWithoutRate(Project $project, ReportFilter $filter): int
    {
        return UsageCosts::missing()
            ->whereBelongsTo($project)
            ->whereHas('unit.item', fn (Builder $items) => $filter->amongItems($items))
            ->whereDate('used_on', '>=', $filter->from)
            ->whereDate('used_on', '<=', $filter->until)
            ->count();
    }
}
