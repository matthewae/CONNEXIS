<?php

namespace App\Modules\Equipment\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Equipment\UsageState;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the daily usage sheets say, without any price. Both versions of a report count with it, so their
 * days and hours cannot differ.
 */
final class DailyUsage
{
    /**
     * Equipment that worked. Columns: item_code, item_name, units, days, hours.
     */
    public function perItem(Project $project, ReportFilter $filter): Builder
    {
        return $this->records($project, $filter)
            ->whereIn('records.state', array_column(UsageState::working(), 'value'))
            ->groupBy('items.id', 'items.code', 'items.name')
            ->select('items.code as item_code', 'items.name as item_name')
            ->selectRaw('COUNT(DISTINCT records.equipment_unit_id) as units, SUM(records.hours) as hours')
            ->selectRaw($this->days().' as days')
            ->orderBy('items.name')
            ->orderBy('items.id');
    }

    /**
     * Columns: equipment_unit_id, recorded, days, hours, idle, broken.
     */
    public function perUnit(Project $project, ReportFilter $filter): Builder
    {
        return $this->records($project, $filter)
            ->groupBy('records.equipment_unit_id')
            ->select('records.equipment_unit_id')
            ->selectRaw('COUNT(*) as recorded, SUM(records.hours) as hours')
            ->selectRaw($this->days().' as days')
            ->selectRaw('SUM(CASE WHEN records.state = ? THEN 1 ELSE 0 END) as idle', [UsageState::Idle->value])
            ->selectRaw('SUM(CASE WHEN records.state = ? THEN 1 ELSE 0 END) as broken', [UsageState::Broken->value]);
    }

    /**
     * Every recorded day. Columns: occurred_on, item_code, item_name, unit_code, serial_number, state, hours, notes.
     */
    public function entries(Project $project, ReportFilter $filter): Builder
    {
        return $this->records($project, $filter)
            ->join('equipment_units', 'equipment_units.id', '=', 'records.equipment_unit_id')
            ->select('records.occurred_on', 'items.code as item_code', 'items.name as item_name', 'equipment_units.code as unit_code', 'equipment_units.serial_number', 'records.state', 'records.hours', 'records.notes')
            ->orderBy('records.occurred_on')
            ->orderBy('items.name')
            ->orderBy('equipment_units.code');
    }

    private function records(Project $project, ReportFilter $filter): Builder
    {
        $records = DB::table('equipment_usages')
            ->join('equipment_units as units', 'units.id', '=', 'equipment_usages.equipment_unit_id')
            ->where('equipment_usages.project_id', $project->id)
            ->select('equipment_usages.equipment_unit_id', 'equipment_usages.used_on as occurred_on', 'equipment_usages.state', 'equipment_usages.hours', 'equipment_usages.notes', 'units.item_id');

        return $filter->narrow(DB::query()->fromSub($records, 'records'), 'records')->join('items', 'items.id', '=', 'records.item_id');
    }

    /**
     * Half a day counts as half, as UsageState says.
     */
    private function days(): string
    {
        $cases = implode(' ', array_map(fn (UsageState $state): string => "WHEN records.state = '{$state->value}' THEN {$state->days()}", UsageState::cases()));

        return "SUM(CASE {$cases} ELSE 0 END)";
    }
}
