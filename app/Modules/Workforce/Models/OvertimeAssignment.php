<?php

namespace App\Modules\Workforce\Models;

use App\Core\Approval\Approvable;
use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Concerns\HasAttachments;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Workforce\OvertimeCandidateStatus;
use App\Modules\Workforce\OvertimeMethod;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The plan to let some people work longer on one day. Wages count only the hours that are recorded
 * afterwards.
 *
 * @property int $id
 * @property string $number
 * @property int $project_id
 * @property Carbon $work_date
 * @property string $purpose
 * @property string $planned_end the latest end that was approved
 * @property OvertimeMethod $method
 * @property int $requested_count
 * @property ?int $draw_seed repeats the draw, see OvertimeDraw
 * @property ?int $lookback_days number of days in which the draw counted earlier overtime
 * @property OvertimeStatus $status
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read Project $project
 * @property-read User $author
 * @property-read Collection<int, OvertimeCandidate> $candidates
 * @property-read Collection<int, OvertimeCandidate> $crew
 */
#[Fillable(['number', 'project_id', 'work_date', 'purpose', 'planned_end', 'method', 'requested_count', 'draw_seed', 'lookback_days', 'status', 'created_by'])]
class OvertimeAssignment extends Model implements Approvable, Attachable
{
    use HasAttachments;

    public const APPROVAL_TYPE = 'overtime_assignment';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'method' => OvertimeMethod::class,
            'draw_seed' => 'integer',
            'status' => OvertimeStatus::class,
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
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Everyone who was in the draw or was picked, also those who do not join.
     *
     * @return HasMany<OvertimeCandidate, $this>
     */
    public function candidates(): HasMany
    {
        return $this->hasMany(OvertimeCandidate::class);
    }

    /**
     * The people who join, or who still have to be asked.
     *
     * @return HasMany<OvertimeCandidate, $this>
     */
    public function crew(): HasMany
    {
        return $this->candidates()->whereIn('status', OvertimeCandidateStatus::joining())->orderBy('draw_rank')->orderBy('id');
    }

    public function isDrawn(): bool
    {
        return $this->method === OvertimeMethod::Random;
    }

    /**
     * The approved overtime is over, but nobody has recorded until when people stayed.
     */
    public function awaitsHours(): bool
    {
        return $this->status === OvertimeStatus::Approved && $this->work_date->copy()->setTimeFromTimeString($this->planned_end)->isPast();
    }

    public function approvalType(): string
    {
        return self::APPROVAL_TYPE;
    }

    public function approvalLabel(): string
    {
        return "Lembur {$this->work_date->translatedFormat('j F Y')}: {$this->purpose}";
    }

    public function approvalUrl(): string
    {
        return route('workforce.overtime.show', [$this->loadMissing('project')->project, $this->id], absolute: false);
    }

    public function canBeOpenedBy(User $user): bool
    {
        return $user->can(WorkerAccess::SEE_OVERTIME, $this->loadMissing('project')->project);
    }

    public function auditVisibleWith(): string
    {
        return WorkerAccess::SEE_OVERTIME;
    }

    public function attachmentKinds(): array
    {
        return [AttachmentKind::OvertimeLetter, AttachmentKind::SitePhoto];
    }

    public function attachmentLabel(): string
    {
        return "Lembur {$this->number}";
    }

    public function attachmentUrl(): string
    {
        return $this->approvalUrl();
    }

    public function acceptsAttachmentsFrom(User $user): bool
    {
        $project = $this->loadMissing('project')->project;

        return $this->status !== OvertimeStatus::Cancelled && $project->status->isOpen() && $user->can(WorkerAccess::MANAGE_OVERTIME, $project);
    }

    public function keepsAttachments(): bool
    {
        return ! $this->status->isEditable();
    }
}
