<?php

namespace App\Modules\Equipment\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Equipment\EquipmentModule;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * What equipment cost a project, for the company only.
 */
final class EquipmentCosts
{
    /** A cancellation is added to the line that it takes back. */
    private const LABEL = 'COALESCE(originals.description, cost_entries.description)';

    /**
     * One row per kind of equipment, way of counting, and client price. Columns: label, item_code, quantity,
     * total_cost, unit_price, total_price. The price is null as long as no margin applies.
     */
    public function rows(Project $project, ReportFilter $filter): Builder
    {
        return $this->costs($project, $filter)
            ->groupByRaw(self::LABEL)
            ->groupBy('items.code', 'prices.unit_price')
            ->select('items.code as item_code', 'prices.unit_price')
            ->selectRaw(self::LABEL.' as label, SUM(cost_entries.quantity) as quantity, SUM(cost_entries.total_cost) as total_cost, SUM(prices.total_price) as total_price')
            ->havingRaw('ROUND(SUM(cost_entries.quantity), 4) <> 0 OR ROUND(SUM(cost_entries.total_cost), 2) <> 0')
            ->orderBy('label')
            ->orderBy('prices.unit_price');
    }

    /**
     * Every single cost with its date and the unit or rental it comes from.
     */
    public function entries(Project $project, ReportFilter $filter): Builder
    {
        return $this->costs($project, $filter)
            ->leftJoin('equipment_usages', fn (JoinClause $join) => $join->on('equipment_usages.id', '=', 'cost_entries.source_id')->where('cost_entries.source_type', 'equipment_usage'))
            ->leftJoin('equipment_units', 'equipment_units.id', '=', 'equipment_usages.equipment_unit_id')
            ->leftJoin('equipment_rental_charges', fn (JoinClause $join) => $join->on('equipment_rental_charges.id', '=', 'cost_entries.source_id')->where('cost_entries.source_type', 'equipment_rental_charge'))
            ->leftJoin('equipment_rentals', 'equipment_rentals.id', '=', 'equipment_rental_charges.equipment_rental_id')
            ->leftJoin('vendors', 'vendors.id', '=', 'equipment_rentals.vendor_id')
            ->select(
                'cost_entries.occurred_on', 'cost_entries.description as label', 'cost_entries.source_type', 'items.code as item_code', 'cost_entries.quantity', 'cost_entries.unit_cost',
                'cost_entries.total_cost', 'prices.unit_price', 'prices.total_price', 'equipment_units.code as unit_code', 'equipment_rentals.number as rental_number', 'vendors.name as vendor_name',
            )
            ->orderBy('cost_entries.occurred_on')
            ->orderBy('cost_entries.id');
    }

    private function costs(Project $project, ReportFilter $filter): Builder
    {
        $prices = DB::table('charge_calculations')
            ->join('charge_entries', 'charge_entries.id', '=', 'charge_calculations.charge_entry_id')
            ->whereNull('charge_entries.replaced_at')
            ->where('charge_entries.project_id', $project->id)
            ->select('charge_calculations.cost_entry_id', 'charge_entries.unit_price', 'charge_entries.total_price');

        return $filter->narrow(DB::table('cost_entries'), 'cost_entries')
            ->leftJoin('cost_entries as originals', 'originals.id', '=', 'cost_entries.reverses_id')
            ->leftJoin('items', 'items.id', '=', 'cost_entries.item_id')
            ->leftJoinSub($prices, 'prices', fn (JoinClause $join) => $join->on('prices.cost_entry_id', '=', 'cost_entries.id'))
            ->where('cost_entries.project_id', $project->id)
            ->where('cost_entries.module', EquipmentModule::KEY);
    }
}
