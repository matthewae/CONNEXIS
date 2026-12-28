<?php

namespace App\Core\Costing;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * What projects cost the company in every module, and what the client pays for it. For the company only.
 */
final class ProjectCosts
{
    /** A cancellation is added to the line that it takes back. */
    private const LABEL = 'COALESCE(originals.description, cost_entries.description)';

    private const TOTALS = 'SUM(cost_entries.total_cost) as total_cost, SUM(prices.total_price) as total_price, '
        .'SUM(CASE WHEN cost_entries.is_chargeable = 1 AND prices.cost_entry_id IS NULL THEN 1 ELSE 0 END) as unpriced';

    /**
     * One row per module and kind of cost. Columns: module, is_chargeable, item_id, item_code, item_name,
     * unit_symbol, description, quantity, total_cost, total_price, and the number of costs without a price.
     */
    public function rows(Project $project, ReportFilter $filter): Builder
    {
        return $this->costs([$project->id], $filter)
            ->groupByRaw(self::LABEL)
            ->groupBy('cost_entries.module', 'cost_entries.is_chargeable', 'items.id', 'items.code', 'items.name', 'units.symbol')
            ->select('cost_entries.module', 'cost_entries.is_chargeable', 'items.id as item_id', 'items.code as item_code', 'items.name as item_name', 'units.symbol as unit_symbol')
            ->selectRaw(self::LABEL.' as description, SUM(cost_entries.quantity) as quantity, '.self::TOTALS)
            ->havingRaw('ROUND(SUM(cost_entries.quantity), 4) <> 0 OR ROUND(SUM(cost_entries.total_cost), 2) <> 0 OR ROUND(COALESCE(SUM(prices.total_price), 0), 2) <> 0');
    }

    /**
     * One row per project, module, and whoever pays. Columns: project_id, module, is_chargeable, total_cost,
     * total_price, and the number of costs without a price.
     *
     * @param  list<int>  $projectIds
     */
    public function totals(array $projectIds, ReportFilter $filter): Builder
    {
        return $this->costs($projectIds, $filter)
            ->groupBy('cost_entries.project_id', 'cost_entries.module', 'cost_entries.is_chargeable')
            ->select('cost_entries.project_id', 'cost_entries.module', 'cost_entries.is_chargeable')
            ->selectRaw(self::TOTALS);
    }

    /**
     * Every single cost with its date, for whoever wants to calculate further in Excel.
     *
     * @param  list<int>  $projectIds
     */
    public function entries(array $projectIds, ReportFilter $filter): Builder
    {
        return $this->costs($projectIds, $filter)
            ->join('projects', 'projects.id', '=', 'cost_entries.project_id')
            ->select(
                'projects.code as project_code', 'projects.name as project_name', 'cost_entries.module', 'cost_entries.occurred_on', 'cost_entries.description',
                'items.code as item_code', 'items.name as item_name', 'units.symbol as unit_symbol', 'cost_entries.quantity', 'cost_entries.unit_cost',
                'cost_entries.total_cost', 'cost_entries.is_chargeable', 'prices.unit_price', 'prices.total_price',
            )
            ->orderBy('projects.name')
            ->orderBy('cost_entries.occurred_on')
            ->orderBy('cost_entries.id');
    }

    /**
     * @param  list<int>  $projectIds
     */
    private function costs(array $projectIds, ReportFilter $filter): Builder
    {
        $prices = DB::table('charge_calculations')
            ->join('charge_entries', 'charge_entries.id', '=', 'charge_calculations.charge_entry_id')
            ->whereNull('charge_entries.replaced_at')
            ->whereIn('charge_entries.project_id', $projectIds)
            ->select('charge_calculations.cost_entry_id', 'charge_entries.unit_price', 'charge_entries.total_price');

        return $filter->narrow(DB::table('cost_entries'), 'cost_entries')
            ->leftJoin('cost_entries as originals', 'originals.id', '=', 'cost_entries.reverses_id')
            ->leftJoin('items', 'items.id', '=', 'cost_entries.item_id')
            ->leftJoin('units', 'units.id', '=', 'items.unit_id')
            ->leftJoinSub($prices, 'prices', fn (JoinClause $join) => $join->on('prices.cost_entry_id', '=', 'cost_entries.id'))
            ->whereIn('cost_entries.project_id', $projectIds);
    }
}
