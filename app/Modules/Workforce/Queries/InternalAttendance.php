<?php

namespace App\Modules\Workforce\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Recorded attendance for the company, with leave and with the hours of every day.
 */
final class InternalAttendance
{
    /**
     * One row per worker and day. Columns: worker_id, worker_name, worker_code, worker_class, position_id,
     * position_name, work_date, status, day_fraction, checked_in_at, checked_out_at.
     */
    public function rows(Project $project, ReportFilter $filter): Builder
    {
        return $filter->matching(DB::table('attendances'), 'workers.name', 'workers.code')
            ->join('workers', 'workers.id', '=', 'attendances.worker_id')
            ->join('positions', 'positions.id', '=', 'attendances.position_id')
            ->where('attendances.project_id', $project->id)
            ->whereBetween('attendances.work_date', [$filter->from, $filter->until])
            ->select([
                'attendances.worker_id', 'workers.name as worker_name', 'workers.code as worker_code', 'attendances.worker_class',
                'attendances.position_id', 'positions.name as position_name', 'attendances.work_date', 'attendances.status',
                'attendances.day_fraction', 'attendances.checked_in_at', 'attendances.checked_out_at',
            ])
            ->orderBy('workers.name')
            ->orderBy('workers.id')
            ->orderBy('attendances.work_date');
    }
}
