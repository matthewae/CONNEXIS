<?php

namespace App\Modules\Procurement\Models;

use App\Core\Approval\Approvable;
use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Concerns\HasAttachments;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Procurement\Database\Factories\RequisitionFactory;
use App\Modules\Procurement\RequisitionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What a project needs. Nothing is bought before it is approved.
 *
 * @property int $id
 * @property string $number
 * @property int $project_id
 * @property int $requested_by
 * @property string $purpose
 * @property Carbon $needed_on
 * @property ?string $notes
 * @property RequisitionStatus $status
 * @property Carbon $created_at
 * @property-read Project $project
 * @property-read User $requester
 * @property-read Collection<int, RequisitionItem> $items
 */
#[Fillable(['number', 'project_id', 'requested_by', 'purpose', 'needed_on', 'notes', 'status'])]
#[UseFactory(RequisitionFactory::class)]
class Requisition extends Model implements Approvable, Attachable
{
    public const APPROVAL_TYPE = 'requisition';

    /** @use HasFactory<RequisitionFactory> */
    use HasAttachments, HasFactory, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'needed_on' => 'date',
            'status' => RequisitionStatus::class,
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
     * @return HasMany<RequisitionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(RequisitionItem::class)->orderBy('id');
    }

    /**
     * Goods are needed soon or already late, and nothing is on its way yet.
     */
    public function isUrgent(): bool
    {
        return $this->status === RequisitionStatus::Approved && $this->needed_on->lte(today()->addDays(2));
    }

    public function approvalType(): string
    {
        return self::APPROVAL_TYPE;
    }

    public function approvalLabel(): string
    {
        return "Permintaan {$this->number}";
    }

    public function approvalUrl(): string
    {
        return route('procurement.requisitions.show', [$this->loadMissing('project')->project, $this->id], absolute: false);
    }

    public function canBeOpenedBy(User $user): bool
    {
        return $user->can('procurement.requests.view', $this->loadMissing('project')->project);
    }

    public function attachmentKinds(): array
    {
        return [AttachmentKind::Specification, AttachmentKind::Photo, AttachmentKind::Calculation, AttachmentKind::Quotation, AttachmentKind::Other];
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
        return ! in_array($this->status, [RequisitionStatus::Completed, RequisitionStatus::Cancelled], true)
            && $user->can('procurement.requests.manage', $this->loadMissing('project')->project);
    }

    public function keepsAttachments(): bool
    {
        return ! $this->status->isEditable();
    }

    public function auditLabel(): string
    {
        return $this->number;
    }

    public function auditProjectId(): int
    {
        return $this->project_id;
    }

    /**
     * Status changes are recorded as submissions, decisions, and cancellations.
     *
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['project_id', 'number', 'requested_by', 'status'];
    }
}
