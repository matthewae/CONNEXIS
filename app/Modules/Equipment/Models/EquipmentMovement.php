<?php

namespace App\Modules\Equipment\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Concerns\HasAttachments;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\MovementType;
use App\Modules\Procurement\Contracts\FulfilsRequests;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One event in the life of one or more units, such as a handover with its report. It is never changed,
 * only cancelled.
 *
 * @property int $id
 * @property string $number
 * @property MovementType $type
 * @property ?int $project_id the project that keeps the document, or null when it stayed in the store
 * @property ?int $from_project_id null for the store of the company
 * @property ?int $to_project_id
 * @property Carbon $moved_on
 * @property ?string $handed_by
 * @property ?string $received_by
 * @property ?Carbon $due_on
 * @property ?string $notes
 * @property ?Carbon $cancelled_at
 * @property ?int $cancelled_by
 * @property ?string $cancel_reason
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read Project $project check project_id first
 * @property-read ?Project $fromProject
 * @property-read ?Project $toProject
 * @property-read User $author
 * @property-read ?User $canceller
 * @property-read Collection<int, EquipmentMovementItem> $items
 */
#[Fillable([
    'number', 'type', 'project_id', 'from_project_id', 'to_project_id', 'moved_on', 'handed_by', 'received_by', 'due_on', 'notes',
    'cancelled_at', 'cancelled_by', 'cancel_reason', 'created_by',
])]
class EquipmentMovement extends Model implements Attachable, FulfilsRequests
{
    use HasAttachments, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'moved_on' => 'date',
            'due_on' => 'date',
            'cancelled_at' => 'datetime',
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
     * @return BelongsTo<Project, $this>
     */
    public function fromProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'from_project_id');
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function toProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'to_project_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return HasMany<EquipmentMovementItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(EquipmentMovementItem::class)->orderBy('id');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Where the units went and who had them, for example "Dari gudang perusahaan ke Ruko Tanjung Sari,
     * diterima Andi". Load the projects first.
     */
    public function summary(): string
    {
        $name = fn (?Project $project): string => $project === null ? 'gudang perusahaan' : $project->name;
        $people = array_filter([
            $this->handed_by === null ? null : "diserahkan {$this->handed_by}",
            $this->received_by === null ? null : "diterima {$this->received_by}",
            $this->due_on === null ? null : "kembali paling lambat {$this->due_on->translatedFormat('j M Y')}",
        ]);
        $place = $this->type === MovementType::Transfer
            ? "Dari {$name($this->fromProject)} ke {$name($this->toProject)}"
            : 'Di '.$name($this->toProject ?? $this->fromProject);

        return implode(', ', [$place, ...$people]);
    }

    /**
     * Someone in the project that gave the units away reads the document from there.
     */
    public function url(?Project $from = null, string $route = 'show'): string
    {
        $project = $from !== null && $this->isShownIn($from)
            ? $from
            : ($this->project_id === null ? null : $this->loadMissing('project')->project);

        return $project === null
            ? route("equipment.store.movements.{$route}", $this->id, absolute: false)
            : route("equipment.movements.{$route}", [$project, $this->id], absolute: false);
    }

    /**
     * Whether the document belongs on the pages of a project, or of the store when there is none.
     */
    public function isShownIn(?Project $project): bool
    {
        return $project === null
            ? $this->project_id === null
            : in_array($project->id, [$this->from_project_id, $this->to_project_id], true);
    }

    public function attachmentKinds(): array
    {
        return [AttachmentKind::Photo, AttachmentKind::HandoverLetter, AttachmentKind::DeliveryNote, AttachmentKind::Other];
    }

    public function attachmentLabel(): string
    {
        return "Serah terima alat {$this->number}";
    }

    public function attachmentUrl(): string
    {
        return $this->url();
    }

    public function canBeOpenedBy(User $user): bool
    {
        $this->loadMissing('fromProject', 'toProject');

        return $user->can(EquipmentAccess::VIEW)
            || ($this->fromProject !== null && $user->can(EquipmentAccess::VIEW, $this->fromProject))
            || ($this->toProject !== null && $user->can(EquipmentAccess::VIEW, $this->toProject));
    }

    public function acceptsAttachmentsFrom(User $user): bool
    {
        return $this->project_id !== null && ! $this->isCancelled()
            && $user->can(EquipmentAccess::MANAGE, $this->loadMissing('project')->project);
    }

    public function keepsAttachments(): bool
    {
        return true;
    }

    public function fulfilmentLabel(): string
    {
        return $this->number;
    }

    public function fulfilmentUrl(): string
    {
        return $this->url();
    }

    public function auditLabel(): string
    {
        return "{$this->type->label()} {$this->number}";
    }

    public function auditProjectId(): ?int
    {
        return $this->project_id;
    }

    public function auditVisibleWith(): string
    {
        return EquipmentAccess::VIEW;
    }

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    protected function auditReferences(): array
    {
        return ['from_project_id' => [Project::class, 'name'], 'to_project_id' => [Project::class, 'name']];
    }

    /**
     * A cancellation is recorded with its reason instead.
     *
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['project_id', 'number', 'cancelled_at', 'cancelled_by', 'cancel_reason'];
    }
}
