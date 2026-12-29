<?php

namespace App\Modules\Workforce\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Workforce\OvertimeCandidateStatus;
use App\Modules\Workforce\OvertimeStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Overtime for the company, with the letter and the work it was for.
 */
final class InternalOvertime
{
    /**
     * One row per worker and overtime that really happened. Columns: worker_id, worker_name, worker_code,
     * worker_class, position_id, position_name, work_date, starts_at, ended_at, minutes, number, purpose.
     */
    public function rows(Project $project, ReportFilter $filter): Builder
    {
        return $filter->matching(DB::table('overtime_candidates'), 'workers.name', 'workers.code')
            ->join('overtime_assignments', 'overtime_assignments.id', '=', 'overtime_candidates.overtime_assignment_id')
            ->join('workers', 'workers.id', '=', 'overtime_candidates.worker_id')
            ->leftJoin('attendances', fn (JoinClause $join) => $join
                ->on('attendances.worker_id', '=', 'overtime_candidates.worker_id')
                ->on('attendances.project_id', '=', 'overtime_assignments.project_id')
                ->on('attendances.work_date', '=', 'overtime_assignments.work_date'))
            ->join('positions', 'positions.id', '=', DB::raw('COALESCE(attendances.position_id, workers.position_id)'))
            ->where('overtime_assignments.project_id', $project->id)
            ->where('overtime_assignments.status', OvertimeStatus::Completed->value)
            ->where('overtime_candidates.status', OvertimeCandidateStatus::Accepted->value)
            ->where('overtime_candidates.minutes', '>', 0)
            ->whereBetween('overtime_assignments.work_date', [$filter->from, $filter->until])
            ->select([
                'overtime_candidates.worker_id', 'workers.name as worker_name', 'workers.code as worker_code', 'overtime_candidates.worker_class',
                'positions.id as position_id', 'positions.name as position_name', 'overtime_assignments.work_date', 'overtime_candidates.starts_at',
                'overtime_candidates.ended_at', 'overtime_candidates.minutes', 'overtime_assignments.number', 'overtime_assignments.purpose',
            ])
            ->orderBy('workers.name')
            ->orderBy('workers.id')
            ->orderBy('overtime_assignments.work_date')
            ->orderBy('overtime_candidates.id');
    }
}
