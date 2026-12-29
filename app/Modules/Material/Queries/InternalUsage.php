<?php

namespace App\Modules\Material\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Used material for the company: what it cost, what the client pays, and what is left.
 */
final class InternalUsage
{
    /** Costs of everything that leaves a warehouse are material costs. */
    public const MODULE = 'material';

    /**
     * The same rows as in the version for the client, followed by the costs that the company carries.
     * Columns: is_chargeable, item_id, item_code, item_name, unit_symbol, quantity, total_cost, unit_price,
     * total_price. The price is null as long as no margin applies.
     */
    public function rows(Project $project, ReportFilter $filter): Builder
    {
        return $this->costs($project, $filter)
            ->groupBy('cost_entries.is_chargeable', 'items.id', 'items.code', 'items.name', 'units.symbol', 'prices.unit_price')
            ->select('cost_entries.is_chargeable', 'items.id as item_id', 'items.code as item_code', 'items.name as item_name', 'units.symbol as unit_symbol', 'prices.unit_price')
            ->selectRaw('SUM(cost_entries.quantity) as quantity, SUM(cost_entries.total_cost) as total_cost, SUM(prices.total_price) as total_price')
            ->havingRaw('ROUND(SUM(cost_entries.quantity), 4) <> 0 OR ROUND(SUM(cost_entries.total_cost), 2) <> 0')
            ->orderByDesc('cost_entries.is_chargeable')
            ->orderBy('items.name')
            ->orderBy('items.id')
            ->orderBy('prices.unit_price');
    }

    /**
     * Every single cost with its date, for whoever wants to calculate further in Excel.
     */
    public function entries(Project $project, ReportFilter $filter): Builder
    {
        return $this->costs($project, $filter)
            ->select(
                'cost_entries.occurred_on', 'items.code as item_code', 'items.name as item_name', 'units.symbol as unit_symbol',
                'cost_entries.quantity', 'cost_entries.unit_cost', 'cost_entries.total_cost', 'cost_entries.is_chargeable', 'prices.unit_price', 'prices.total_price',
            )
            ->orderBy('cost_entries.occurred_on')
            ->orderBy('cost_entries.id');
    }

    /**
     * Rows that the client pays for, with or without a price.
     */
    public function chargeable(Project $project, ReportFilter $filter): Builder
    {
        return $this->rows($project, $filter)->where('cost_entries.is_chargeable', true);
    }

    private function costs(Project $project, ReportFilter $filter): Builder
    {
        $prices = DB::table('charge_calculations')
            ->join('charge_entries', 'charge_entries.id', '=', 'charge_calculations.charge_entry_id')
            ->whereNull('charge_entries.replaced_at')
            ->where('charge_entries.project_id', $project->id)
            ->select('charge_calculations.cost_entry_id', 'charge_entries.unit_price', 'charge_entries.total_price');

        return $filter->narrow(DB::table('cost_entries'), 'cost_entries')
            ->join('items', 'items.id', '=', 'cost_entries.item_id')
            ->join('units', 'units.id', '=', 'items.unit_id')
            ->leftJoinSub($prices, 'prices', fn (JoinClause $join) => $join->on('prices.cost_entry_id', '=', 'cost_entries.id'))
            ->where('cost_entries.project_id', $project->id)
            ->where('cost_entries.module', self::MODULE);
    }
}
