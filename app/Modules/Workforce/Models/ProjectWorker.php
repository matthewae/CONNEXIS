<?php

namespace App\Modules\Workforce\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Projects\Models\Project;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A worker on the crew of a project. Attendance lists only the crew.
 *
 * @property int $id
 * @property int $project_id
 * @property int $worker_id
 * @property Carbon $joined_on
 * @property ?Carbon $left_on last day on the crew, or null while the worker is still there
 * @property-read Project $project
 * @property-read Worker $worker
 */
#[Fillable(['project_id', 'worker_id', 'joined_on', 'left_on'])]
class ProjectWorker extends Model
{
    use RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joined_on' => 'date',
            'left_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Worker, $this>
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    /**
     * On the crew during at least one day of the period.
     *
     * @param  Builder<ProjectWorker>  $query
     */
    #[Scope]
    protected function during(Builder $query, Carbon $from, ?Carbon $until = null): void
    {
        $query->where('joined_on', '<=', $until ?? $from)
            ->where(fn (Builder $query) => $query->whereNull('left_on')->orWhere('left_on', '>=', $from));
    }

    public function auditLabel(): string
    {
        return $this->loadMissing('worker')->worker->auditLabel();
    }

    public function auditProjectId(): int
    {
        return $this->project_id;
    }

    /**
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['project_id', 'worker_id'];
    }
}
