<?php

namespace App\Modules\Procurement\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Catalog\ItemTracking;
use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Concerns\HasAttachments;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Procurement\GoodsReceiptStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One delivery of a purchase. A purchase may arrive in several deliveries.
 *
 * @property int $id
 * @property string $number
 * @property int $purchase_order_id
 * @property int $project_id
 * @property int $warehouse_id
 * @property Carbon $received_on
 * @property ?string $delivery_note_number
 * @property ?string $notes
 * @property GoodsReceiptStatus $status
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read PurchaseOrder $order
 * @property-read Project $project
 * @property-read User $author
 * @property-read Collection<int, GoodsReceiptItem> $items
 */
#[Fillable(['number', 'purchase_order_id', 'project_id', 'warehouse_id', 'received_on', 'delivery_note_number', 'notes', 'status', 'created_by'])]
class GoodsReceipt extends Model implements Attachable
{
    use HasAttachments, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['received_on' => 'date', 'status' => GoodsReceiptStatus::class];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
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
     * @return HasMany<GoodsReceiptItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class)->orderBy('id');
    }

    /**
     * The receipt of the shop may come with the goods, or have been filed with the purchase before.
     */
    public function hasPurchaseReceipt(): bool
    {
        return $this->hasAttachment(AttachmentKind::Receipt) || $this->order->hasAttachment(AttachmentKind::Receipt);
    }

    /**
     * Whether some of the goods are followed one by one, outside the stock.
     */
    public function bringsUnits(): bool
    {
        return $this->items()->whereRelation('item', 'tracking', ItemTracking::Unit)->exists();
    }

    /**
     * Where the goods went, for a message after they were received.
     */
    public function arrivalNote(): string
    {
        return match (true) {
            ! $this->bringsUnits() => 'Barangnya sudah masuk stok.',
            $this->items()->whereRelation('item', 'tracking', ItemTracking::Quantity)->exists() => 'Barangnya masuk stok, dan alatnya masuk daftar alat.',
            default => 'Alatnya sudah masuk daftar alat.',
        };
    }

    public function attachmentKinds(): array
    {
        return [AttachmentKind::Receipt, AttachmentKind::DeliveryNote, AttachmentKind::TaxInvoice, AttachmentKind::Photo, AttachmentKind::Calculation, AttachmentKind::Other];
    }

    public function attachmentLabel(): string
    {
        return "Penerimaan {$this->number}";
    }

    public function attachmentUrl(): string
    {
        return route('procurement.receipts.show', [$this->loadMissing('project')->project, $this->id], absolute: false);
    }

    public function canBeOpenedBy(User $user): bool
    {
        return $user->can('inventory.view', $this->loadMissing('project')->project);
    }

    public function acceptsAttachmentsFrom(User $user): bool
    {
        return $this->status !== GoodsReceiptStatus::Cancelled
            && $user->can('inventory.manage', $this->loadMissing('project')->project);
    }

    public function keepsAttachments(): bool
    {
        return $this->status !== GoodsReceiptStatus::Draft;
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
        return ['purchase_order_id' => [PurchaseOrder::class, 'number']];
    }

    /**
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['project_id', 'number', 'status', 'warehouse_id'];
    }
}
