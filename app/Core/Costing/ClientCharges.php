<?php

namespace App\Core\Costing;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What a client pays for a project in every module. It reads charge_entries only, which hold no cost, no
 * margin, and no way to either.
 */
final class ClientCharges
{
    /**
     * The same rows as ProjectCosts::rows() has for the client. Columns: module, item_id, item_code,
     * item_name, unit_symbol, description, quantity, total_price.
     */
    public function rows(Project $project, ReportFilter $filter): Builder
    {
        return $filter->narrow(DB::table('charge_entries'), 'charge_entries')
            ->leftJoin('items', 'items.id', '=', 'charge_entries.item_id')
            ->leftJoin('units', 'units.id', '=', 'items.unit_id')
            ->where('charge_entries.project_id', $project->id)
            ->whereNull('charge_entries.replaced_at')
            ->groupBy('charge_entries.module', 'charge_entries.description', 'items.id', 'items.code', 'items.name', 'units.symbol')
            ->select('charge_entries.module', 'charge_entries.description', 'items.id as item_id', 'items.code as item_code', 'items.name as item_name', 'units.symbol as unit_symbol')
            ->selectRaw('SUM(charge_entries.quantity) as quantity, SUM(charge_entries.total_price) as total_price')
            ->havingRaw('ROUND(SUM(charge_entries.quantity), 4) <> 0 OR ROUND(SUM(charge_entries.total_price), 2) <> 0');
    }
}
