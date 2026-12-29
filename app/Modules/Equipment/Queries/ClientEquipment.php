<?php

namespace App\Modules\Equipment\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Equipment\EquipmentModule;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Equipment for a client: how long it worked, and client prices. It never asks who owns the equipment,
 * where it was rented, or what it costs.
 */
final class ClientEquipment
{
    public function __construct(private readonly DailyUsage $usage) {}

    /**
     * Columns: item_code, item_name, units, days, hours.
     */
    public function usage(Project $project, ReportFilter $filter): Builder
    {
        return $this->usage->perItem($project, $filter);
    }

    /**
     * One row per kind of equipment and price, so that a reader can check every line. Columns: label,
     * item_code, quantity, unit_price, total_price.
     */
    public function prices(Project $project, ReportFilter $filter): Builder
    {
        return $filter->narrow(DB::table('charge_entries'), 'charge_entries')
            ->leftJoin('items', 'items.id', '=', 'charge_entries.item_id')
            ->where('charge_entries.project_id', $project->id)
            ->where('charge_entries.module', EquipmentModule::KEY)
            ->whereNull('charge_entries.replaced_at')
            ->groupBy('charge_entries.description', 'items.code', 'charge_entries.unit_price')
            ->select('charge_entries.description as label', 'items.code as item_code', 'charge_entries.unit_price')
            ->selectRaw('SUM(charge_entries.quantity) as quantity, SUM(charge_entries.total_price) as total_price')
            ->havingRaw('ROUND(SUM(charge_entries.quantity), 4) <> 0')
            ->orderBy('charge_entries.description')
            ->orderBy('charge_entries.unit_price');
    }
}
