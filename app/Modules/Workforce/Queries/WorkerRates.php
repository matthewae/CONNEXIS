<?php

namespace App\Modules\Workforce\Queries;

use App\Core\Projects\Models\Project;
use App\Modules\Workforce\Models\WorkerRate;
use Illuminate\Support\Carbon;

/**
 * The daily rate that applies on a date. A rate for the project wins over the general rate.
 *
 * Check the wage permission before showing the result.
 */
final class WorkerRates
{
    /**
     * @param  list<int>  $workerIds
     * @return array<int, string> daily rate by worker, without workers that have none
     */
    public function on(Carbon $date, array $workerIds, ?Project $project = null): array
    {
        $rates = WorkerRate::query()
            ->whereIn('worker_id', $workerIds)
            ->where('effective_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('project_id')->when($project, fn ($query) => $query->orWhere('project_id', $project->id)))
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get();

        // Later entries replace earlier ones, and those of the project come last.
        return $rates->sortBy(fn (WorkerRate $rate): int => $rate->project_id === null ? 0 : 1)
            ->mapWithKeys(fn (WorkerRate $rate): array => [$rate->worker_id => $rate->daily_rate])
            ->all();
    }
}
