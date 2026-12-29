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
     * @param  list<string>  $modules
     * @return Builder<CostEntry>
     */
    public function query(Project $project, array $modules, ReportFilter $filter): Builder
    {
        return $filter->narrow(CostEntry::query(), 'cost_entries')
            ->where('cost_entries.project_id', $project->id)
            ->whereIn('module', $modules)
            ->where('is_chargeable', true)
            ->whereNotExists(fn (QueryBuilder $query) => $query
                ->selectRaw('1')
                ->from('charge_calculations')
                ->join('charge_entries', 'charge_entries.id', '=', 'charge_calculations.charge_entry_id')
                ->whereColumn('charge_calculations.cost_entry_id', 'cost_entries.id')
                ->whereNull('charge_entries.replaced_at'));
    }

    /**
     * @param  list<string>  $modules
     * @return array<string, int> number of costs per module, for modules that have any
     */
    public function count(Project $project, array $modules, ReportFilter $filter): array
    {
        return $this->query($project, $modules, $filter)
            ->toBase()
            ->groupBy('module')
            ->selectRaw('module, COUNT(*) as costs')
            ->pluck('costs', 'module')
            ->map(fn (mixed $costs): int => (int) $costs)
            ->all();
    }
}
