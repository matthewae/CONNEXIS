<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Models\WorkerRate;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SetWorkerRate
{
    public function __construct(private readonly WorkerAccess $access) {}

    /**
     * Older rates stay as they are, so that the wage of last month keeps the rate of last month.
     */
    public function handle(User $actor, Worker $worker, string $dailyRate, Carbon $from, ?Project $project = null): WorkerRate
    {
        $this->access->ensureIn($actor, WorkerAccess::SET_WAGES, $project);

        return DB::transaction(function () use ($actor, $worker, $dailyRate, $from, $project): WorkerRate {
            Worker::query()->whereKey($worker->id)->lockForUpdate()->firstOrFail();

            $scope = ['worker_id' => $worker->id, 'project_id' => $project?->id, 'effective_from' => $from];
            $rate = WorkerRate::query()->where($scope)->first() ?? new WorkerRate($scope);
            $rate->fill(['daily_rate' => $dailyRate, 'created_by' => $actor->id])->save();

            return $rate;
        });
    }

    public function cancel(User $actor, WorkerRate $rate): void
    {
        $this->access->ensureIn($actor, WorkerAccess::SET_WAGES, $rate->loadMissing('project')->project);

        if (! $rate->isScheduled()) {
            throw new BusinessRuleViolation('Tarif yang sudah berlaku tidak bisa dihapus. Catat tarif baru sebagai gantinya.');
        }

        $rate->delete();
    }
}
