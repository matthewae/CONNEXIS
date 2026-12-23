<?php

namespace App\Modules\Workforce\Models;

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
 * The attendance of one project on one day, with its photos and letters.
 *
 * @property int $id
 * @property int $project_id
 * @property Carbon $work_date
 * @property int $recorded_by who saved it last
 * @property Carbon $updated_at
 * @property-read Project $project
 * @property-read User $recorder
 * @property-read Collection<int, Attendance> $attendances
 */
#[Fillable(['project_id', 'work_date', 'recorded_by'])]
class AttendanceSheet extends Model implements Attachable
{
    use HasAttachments;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['work_date' => 'date'];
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
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function attachmentKinds(): array
    {
        return [AttachmentKind::SitePhoto, AttachmentKind::AbsenceLetter];
    }

    public function attachmentLabel(): string
    {
        return $this->label();
    }

    public function attachmentUrl(): string
    {
        return route('workforce.attendance.day', [$this->loadMissing('project')->project, $this->work_date->toDateString()], absolute: false);
    }

    public function canBeOpenedBy(User $user): bool
    {
        return $user->can('workforce.attendance.view', $this->loadMissing('project')->project);
    }

    /**
     * A doctor's letter often arrives days later, so files are welcome as long as the project runs.
     */
    public function acceptsAttachmentsFrom(User $user): bool
    {
        $project = $this->loadMissing('project')->project;

        return $project->status->isOpen() && $user->can('workforce.attendance.manage', $project);
    }

    public function keepsAttachments(): bool
    {
        return $this->work_date->isBefore(today());
    }

    public function label(): string
    {
        return self::labelFor($this->work_date);
    }

    /**
     * What the history and approvals call the attendance of one day.
     */
    public static function labelFor(Carbon $date): string
    {
        return 'Absensi '.$date->translatedFormat('j F Y');
    }
}
