<?php

namespace App\Modules\Workforce\Models;

use App\Core\Approval\Approvable;
use App\Core\Approval\ApprovalStatus;
use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Concerns\HasAttachments;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A change of attendance that can no longer be made directly. The attendance changes when it is approved.
 *
 * @property int $id
 * @property int $project_id
 * @property Carbon $work_date
 * @property string $reason
 * @property ApprovalStatus $status
 * @property int $requested_by
 * @property Carbon $created_at
 * @property-read Project $project
 * @property-read User $requester
 * @property-read Collection<int, AttendanceCorrectionLine> $lines
 */
#[Fillable(['project_id', 'work_date', 'reason', 'status', 'requested_by'])]
class AttendanceCorrection extends Model implements Approvable, Attachable
{
    public const APPROVAL_TYPE = 'attendance_correction';

    use HasAttachments;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'status' => ApprovalStatus::class,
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
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return HasMany<AttendanceCorrectionLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(AttendanceCorrectionLine::class)->orderBy('id');
    }

    public function approvalType(): string
    {
        return self::APPROVAL_TYPE;
    }

    public function approvalLabel(): string
    {
        return 'Koreksi a'.mb_substr(AttendanceSheet::labelFor($this->work_date), 1);
    }

    public function approvalUrl(): string
    {
        return route('workforce.corrections.show', [$this->loadMissing('project')->project, $this->id], absolute: false);
    }

    public function canBeOpenedBy(User $user): bool
    {
        return $user->can('workforce.attendance.view', $this->loadMissing('project')->project);
    }

    public function auditVisibleWith(): ?string
    {
        return null;
    }

    public function attachmentKinds(): array
    {
        return [AttachmentKind::AbsenceLetter, AttachmentKind::SitePhoto, AttachmentKind::Other];
    }

    public function attachmentLabel(): string
    {
        return $this->approvalLabel();
    }

    public function attachmentUrl(): string
    {
        return $this->approvalUrl();
    }

    public function acceptsAttachmentsFrom(User $user): bool
    {
        return $this->status === ApprovalStatus::Pending
            && $user->can('workforce.attendance.manage', $this->loadMissing('project')->project);
    }

    public function keepsAttachments(): bool
    {
        return $this->status !== ApprovalStatus::Pending;
    }
}
