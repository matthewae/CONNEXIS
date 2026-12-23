<?php

namespace App\Core\Costing;

use App\Core\Costing\Models\CostEntry;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Finds costs that a client should pay but that have no price yet.
 */
final class UnpricedCosts
{
    /**
     * @return Builder<CostEntry>
     */
    public function query(Project $project, string $module, ReportFilter $filter): Builder
    {
        return $filter->narrow(CostEntry::query(), 'cost_entries')
            ->where('cost_entries.project_id', $project->id)
            ->where('module', $module)
            ->where('is_chargeable', true)
            ->whereNotExists(fn (QueryBuilder $query) => $query
                ->selectRaw('1')
                ->from('charge_calculations')
                ->join('charge_entries', 'charge_entries.id', '=', 'charge_calculations.charge_entry_id')
                ->whereColumn('charge_calculations.cost_entry_id', 'cost_entries.id')
                ->whereNull('charge_entries.replaced_at'));
    }
}
