<?php

namespace App\Modules\Material\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Used material for a client: volumes and client prices. It reads charge_entries only, which hold no
 * cost, no margin, and no way to either.
 */
final class ExternalUsage
{
    /**
     * One row per item and price, so that a reader can check every line: volume times price.
     * Columns: item_id, item_code, item_name, unit_symbol, quantity, unit_price, total_price.
     */
    public function rows(Project $project, ReportFilter $filter): Builder
    {
        return $filter->narrow(DB::table('charge_entries'), 'charge_entries')
            ->join('items', 'items.id', '=', 'charge_entries.item_id')
            ->join('units', 'units.id', '=', 'items.unit_id')
            ->where('charge_entries.project_id', $project->id)
            ->where('charge_entries.module', InternalUsage::MODULE)
            ->whereNull('charge_entries.replaced_at')
            ->groupBy('items.id', 'items.code', 'items.name', 'units.symbol', 'charge_entries.unit_price')
            ->select('items.id as item_id', 'items.code as item_code', 'items.name as item_name', 'units.symbol as unit_symbol', 'charge_entries.unit_price')
            ->selectRaw('SUM(charge_entries.quantity) as quantity, SUM(charge_entries.total_price) as total_price')
            ->havingRaw('ROUND(SUM(charge_entries.quantity), 4) <> 0')
            ->orderBy('items.name')
            ->orderBy('items.id')
            ->orderBy('charge_entries.unit_price');
    }
}
