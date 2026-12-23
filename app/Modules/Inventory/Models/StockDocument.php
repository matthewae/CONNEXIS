<?php

namespace App\Modules\Inventory\Models;

use App\Core\Approval\Approvable;
use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Concerns\HasAttachments;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Inventory\StockDocumentStatus;
use App\Modules\Inventory\StockDocumentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A stock transaction that does not come from a purchase. Only an adjustment needs approval.
 *
 * @property int $id
 * @property string $number
 * @property StockDocumentType $type
 * @property int $project_id the project that uses the goods, or in which the transaction was recorded
 * @property int $warehouse_id
 * @property ?int $destination_warehouse_id only for a transfer
 * @property ?int $issue_id only for a return: the issue from which the goods come back
 * @property Carbon $occurred_on
 * @property ?string $work_area what the goods are used for
 * @property ?string $received_by who took the goods
 * @property ?string $reason
 * @property StockDocumentStatus $status
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read Project $project
 * @property-read Warehouse $warehouse
 * @property-read ?Warehouse $destination
 * @property-read ?StockDocument $issue
 * @property-read User $author
 * @property-read Collection<int, StockDocumentItem> $items
 * @property-read Collection<int, StockDocument> $returns
 */
#[Fillable([
    'number', 'type', 'project_id', 'warehouse_id', 'destination_warehouse_id', 'issue_id', 'occurred_on',
    'work_area', 'received_by', 'reason', 'status', 'created_by',
])]
class StockDocument extends Model implements Approvable, Attachable
{
    use HasAttachments, RecordsChanges;

    public const APPROVAL_TYPE = 'stock-adjustment';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockDocumentType::class,
            'occurred_on' => 'date',
            'status' => StockDocumentStatus::class,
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
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'destination_warehouse_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(self::class, 'issue_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(self::class, 'issue_id')->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<StockDocumentItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StockDocumentItem::class)->orderBy('id');
    }

    public function approvalType(): string
    {
        return self::APPROVAL_TYPE;
    }

    public function approvalLabel(): string
    {
        return "{$this->type->label()} {$this->number}";
    }

    public function approvalUrl(): string
    {
        return route('inventory.documents.show', [$this->loadMissing('project')->project, $this->id], absolute: false);
    }

    public function canBeOpenedBy(User $user): bool
    {
        return $user->can('inventory.view', $this->loadMissing('project')->project);
    }

    public function attachmentKinds(): array
    {
        return [AttachmentKind::Photo, AttachmentKind::DeliveryNote, AttachmentKind::Calculation, AttachmentKind::Other];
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
        return in_array($this->status, [StockDocumentStatus::Pending, StockDocumentStatus::Recorded], true)
            && $user->can('inventory.manage', $this->loadMissing('project')->project);
    }

    public function keepsAttachments(): bool
    {
        return true;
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
     * @return array<string, array{class-string<Model>, string}>
     */
    protected function auditReferences(): array
    {
        return ['warehouse_id' => [Warehouse::class, 'name'], 'destination_warehouse_id' => [Warehouse::class, 'name'], 'issue_id' => [self::class, 'number']];
    }

    /**
     * Status changes are recorded as submissions, decisions, and cancellations.
     *
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['project_id', 'number', 'status'];
    }
}
