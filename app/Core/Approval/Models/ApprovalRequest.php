<?php

namespace App\Core\Approval\Models;

use App\Core\Approval\Approvable;
use App\Core\Approval\ApprovalStatus;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One submission. The steps are copied at submission, so a later change of the flow does not affect it.
 *
 * @property int $id
 * @property string $document_type
 * @property string $approvable_type
 * @property int $approvable_id
 * @property string $subject_label
 * @property int $project_id
 * @property int $submitted_by
 * @property list<array{role_id: int, role: string}> $steps
 * @property int $current_step
 * @property ?int $current_role_id
 * @property ApprovalStatus $status
 * @property ?Carbon $completed_at
 * @property Carbon $created_at
 * @property-read Model&Approvable $approvable
 * @property-read Project $project
 * @property-read User $submitter
 */
#[Fillable(['document_type', 'subject_label', 'project_id', 'submitted_by', 'steps', 'current_step', 'current_role_id', 'status', 'completed_at'])]
class ApprovalRequest extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'steps' => 'array',
            'status' => ApprovalStatus::class,
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return HasMany<ApprovalAction, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(ApprovalAction::class);
    }

    public function isLastStep(): bool
    {
        return $this->current_step >= count($this->steps);
    }

    public function currentRoleLabel(): string
    {
        return $this->steps[$this->current_step - 1]['role'];
    }
}
