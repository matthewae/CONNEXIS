<?php

namespace App\Modules\Workforce\Queries;

use App\Core\Projects\Models\Project;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Models\Worker;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * The people on a project during a period, with what was recorded about them.
 */
final class CrewAttendance
{
    /**
     * The crew, and everyone who has attendance in the period even though they left the crew.
     *
     * @return Collection<int, Worker>
     */
    public function workers(Project $project, Carbon $from, Carbon $until): Collection
    {
        $crew = ProjectWorker::query()->whereBelongsTo($project)->during($from, $until)->select('worker_id');
        $recorded = Attendance::query()->where('project_id', $project->id)->whereBetween('work_date', [$from, $until])->select('worker_id');

        return Worker::query()
            ->where(fn ($query) => $query->whereIn('id', $crew)->orWhereIn('id', $recorded))
            ->with('position')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Attendance>
     */
    public function records(Project $project, Carbon $from, Carbon $until): Collection
    {
        return Attendance::query()
            ->where('project_id', $project->id)
            ->whereBetween('work_date', [$from, $until])
            ->get();
    }

    /**
     * The part of a day that workers already spent on other projects. Do not name those projects,
     * because the user may not know them.
     *
     * @param  list<int>  $workerIds
     * @return array<int, float>
     */
    public function fractionsElsewhere(Project $project, Carbon $date, array $workerIds): array
    {
        return Attendance::query()
            ->whereNot('project_id', $project->id)
            ->where('work_date', $date)
            ->where('day_fraction', '>', 0)
            ->whereIn('worker_id', $workerIds)
            ->groupBy('worker_id')
            ->selectRaw('worker_id, SUM(day_fraction) as fraction')
            ->pluck('fraction', 'worker_id')
            ->map(fn (mixed $fraction): float => (float) $fraction)
            ->all();
    }
}
