<?php

namespace App\Modules\Logistics\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Logistics\LogisticsModule;
use App\Modules\Logistics\TransportStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Transport for a client: what was moved, and client prices. It never asks who carried it, what that cost,
 * or where it came from, because a pickup address often is a supplier.
 */
final class ClientTransport
{
    /**
     * One row per day, kind of transport, and load. Columns: completed_on, type_name, description, unit, quantity.
     */
    public function loads(Project $project, ReportFilter $filter): Builder
    {
        return DB::table('transport_lines')
            ->join('transport_orders', 'transport_orders.id', '=', 'transport_lines.transport_order_id')
            ->join('transport_types', 'transport_types.id', '=', 'transport_orders.transport_type_id')
            ->join('units', 'units.id', '=', 'transport_lines.unit_id')
            ->where('transport_orders.project_id', $project->id)
            ->where('transport_orders.status', TransportStatus::Completed)
            ->whereDate('transport_orders.completed_on', '>=', $filter->from)
            ->whereDate('transport_orders.completed_on', '<=', $filter->until)
            ->where('transport_lines.actual_quantity', '>', 0)
            ->groupBy('transport_orders.completed_on', 'transport_types.name', 'transport_lines.description', 'units.symbol')
            ->select('transport_orders.completed_on', 'transport_types.name as type_name', 'transport_lines.description', 'units.symbol as unit')
            ->selectRaw('SUM(transport_lines.actual_quantity) as quantity')
            ->orderBy('transport_orders.completed_on')
            ->orderBy('transport_types.name')
            ->orderBy('transport_lines.description')
            ->orderBy('units.symbol');
    }

    /**
     * One row per load and price, so that a reader can check every line. Columns: label, quantity,
     * unit_price, total_price.
     */
    public function prices(Project $project, ReportFilter $filter): Builder
    {
        return $filter->narrow(DB::table('charge_entries'), 'charge_entries')
            ->where('charge_entries.project_id', $project->id)
            ->where('charge_entries.module', LogisticsModule::KEY)
            ->whereNull('charge_entries.replaced_at')
            ->groupBy('charge_entries.description', 'charge_entries.unit_price')
            ->select('charge_entries.description as label', 'charge_entries.unit_price')
            ->selectRaw('SUM(charge_entries.quantity) as quantity, SUM(charge_entries.total_price) as total_price')
            ->havingRaw('ROUND(SUM(charge_entries.quantity), 4) <> 0')
            ->orderBy('charge_entries.description')
            ->orderBy('charge_entries.unit_price');
    }
}
