<?php

namespace App\Modules\Workforce\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Projects\Models\Project;
use App\Core\Support\Concerns\TakesEffectOnDate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What a worker earns for a full day, in general or on one project. It is an internal cost.
 *
 * @property int $id
 * @property int $worker_id
 * @property ?int $project_id
 * @property string $daily_rate
 * @property Carbon $effective_from
 * @property int $created_by
 * @property-read Worker $worker
 * @property-read ?Project $project
 */
#[Fillable(['worker_id', 'project_id', 'daily_rate', 'effective_from', 'created_by'])]
class WorkerRate extends Model
{
    use RecordsChanges, TakesEffectOnDate;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'daily_rate' => 'decimal:2',
            'effective_from' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Worker, $this>
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function auditLabel(): string
    {
        return $this->loadMissing('worker')->worker->auditLabel();
    }

    public function auditProjectId(): ?int
    {
        return $this->project_id;
    }

    public function auditVisibleWith(): string
    {
        return 'workforce.payroll.view';
    }

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    protected function auditReferences(): array
    {
        return ['project_id' => [Project::class, 'name']];
    }

    /**
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['worker_id'];
    }
}
