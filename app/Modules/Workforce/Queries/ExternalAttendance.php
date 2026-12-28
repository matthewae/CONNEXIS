<?php

namespace App\Modules\Workforce\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Workforce\WorkerClass;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Attendance for a client: who worked on which day. It never asks for a wage, for workers of the company
 * itself, or for the reason why somebody was not there.
 */
final class ExternalAttendance
{
    /**
     * One row per worker and day at work. Columns: worker_id, worker_name, position_id, position_name,
     * work_date, day_fraction.
     */
    public function rows(Project $project, ReportFilter $filter): Builder
    {
        return $filter->matching(DB::table('attendances'), 'workers.name', 'workers.code')
            ->join('workers', 'workers.id', '=', 'attendances.worker_id')
            ->join('positions', 'positions.id', '=', 'attendances.position_id')
            ->where('attendances.project_id', $project->id)
            ->where('attendances.worker_class', WorkerClass::External->value)
            ->where('attendances.day_fraction', '>', 0)
            ->whereBetween('attendances.work_date', [$filter->from, $filter->until])
            ->select([
                'attendances.worker_id', 'workers.name as worker_name', 'attendances.position_id', 'positions.name as position_name',
                'attendances.work_date', 'attendances.day_fraction',
            ])
            ->orderBy('workers.name')
            ->orderBy('workers.id')
            ->orderBy('attendances.work_date');
    }
}
