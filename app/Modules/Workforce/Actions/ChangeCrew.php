<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who works on a project, and from when until when.
 */
final class ChangeCrew
{
    public function __construct(private readonly WorkerAccess $access) {}

    /**
     * @param  list<int>  $workerIds
     * @return int how many workers were added
     */
    public function add(User $actor, Project $project, array $workerIds, Carbon $joinedOn): int
    {
        $this->access->ensureIn($actor, WorkerAccess::MANAGE, $project);

        if (! $project->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah ditutup, jadi pekerjanya tidak bisa ditambah.');
        }

        return DB::transaction(function () use ($project, $workerIds, $joinedOn): int {
            $workers = Worker::query()->whereKey($workerIds)->orderBy('id')->lockForUpdate()->get();
            $added = 0;

            foreach ($workers as $worker) {
                if (! $worker->is_active) {
                    throw new BusinessRuleViolation("{$worker->name} sudah nonaktif. Aktifkan dulu di data pekerja.");
                }

                $crew = ProjectWorker::query()->whereBelongsTo($project)->whereBelongsTo($worker)->first()
                    ?? new ProjectWorker(['project_id' => $project->id, 'worker_id' => $worker->id, 'joined_on' => $joinedOn]);

                if ($crew->exists && $crew->left_on === null) {
                    continue;
                }

                $crew->fill(['joined_on' => $crew->joined_on->min($joinedOn), 'left_on' => null])->save();
                $added++;
            }

            return $added;
        }, attempts: 3);
    }

    /**
     * @param  Carbon  $leftOn  last day on the crew
     */
    public function remove(User $actor, ProjectWorker $crew, Carbon $leftOn): void
    {
        $this->access->ensureIn($actor, WorkerAccess::MANAGE, $crew->loadMissing('project')->project);

        DB::transaction(function () use ($crew, $leftOn): void {
            Worker::query()->whereKey($crew->worker_id)->lockForUpdate()->firstOrFail();
            $this->leave(ProjectWorker::query()->with('worker')->findOrFail($crew->id), $leftOn);
        });
    }

    /**
     * Call inside a transaction that has locked the worker.
     */
    public function leaveAll(User $actor, Worker $worker): void
    {
        $this->access->ensureIn($actor, WorkerAccess::MANAGE, null);

        $worker->crews()->whereNull('left_on')->with('worker')->get()
            ->each(fn (ProjectWorker $crew) => $this->leave($crew, today()));
    }

    private function leave(ProjectWorker $crew, Carbon $leftOn): void
    {
        $lastDay = Attendance::query()->where('project_id', $crew->project_id)->where('worker_id', $crew->worker_id)->max('work_date');

        if ($lastDay === null) {
            $crew->delete();

            return;
        }

        $lastDay = Carbon::parse($lastDay);

        if ($lastDay->isAfter($leftOn)) {
            throw new BusinessRuleViolation("{$crew->worker->name} masih tercatat di absensi {$lastDay->translatedFormat('j F Y')}. Pilih tanggal itu atau sesudahnya.");
        }

        $crew->update(['left_on' => $leftOn]);
    }
}
