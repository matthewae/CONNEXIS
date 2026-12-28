<?php

namespace App\Modules\Procurement\Models;

use App\Core\Approval\Approvable;
use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Catalog\Models\Vendor;
use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Concerns\HasAttachments;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\Database\Factories\PurchaseOrderFactory;
use App\Modules\Procurement\PurchaseOrderStatus;
use App\Modules\Procurement\PurchaseOrderType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A purchase from one vendor. Its amounts are internal prices: check internal-prices.view before
 * passing them to a screen.
 *
 * @property int $id
 * @property string $number
 * @property PurchaseOrderType $type
 * @property int $project_id
 * @property int $vendor_id
 * @property Carbon $ordered_on
 * @property ?Carbon $delivery_on
 * @property ?string $delivery_address
 * @property ?string $terms
 * @property string $subtotal before any discount
 * @property string $discount_amount discount on the whole purchase
 * @property string $discount_total discounts of the lines and of the whole purchase
 * @property TaxMode $tax_mode
 * @property string $tax_rate in percent, as it was on the order date
 * @property string $tax_portion part of the price that is taxed, for example "11/12"
 * @property string $tax_base
 * @property string $tax_total
 * @property string $grand_total
 * @property PurchaseOrderStatus $status
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read Project $project
 * @property-read Vendor $vendor
 * @property-read User $author
 * @property-read Collection<int, PurchaseOrderItem> $items
 */
#[Fillable([
    'number', 'type', 'project_id', 'vendor_id', 'ordered_on', 'delivery_on', 'delivery_address', 'terms',
    'subtotal', 'discount_amount', 'discount_total', 'tax_mode', 'tax_rate', 'tax_portion', 'tax_base', 'tax_total', 'grand_total',
    'status', 'created_by',
])]
#[UseFactory(PurchaseOrderFactory::class)]
class PurchaseOrder extends Model implements Approvable, Attachable
{
    public const APPROVAL_TYPE = 'purchase-order';

    /** @use HasFactory<PurchaseOrderFactory> */
    use HasAttachments, HasFactory, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PurchaseOrderType::class,
            'ordered_on' => 'date',
            'delivery_on' => 'date',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_mode' => TaxMode::class,
            'tax_rate' => 'decimal:4',
            'tax_base' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'status' => PurchaseOrderStatus::class,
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
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<GoodsReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class)->orderBy('id');
    }

    /**
     * The vendor promised a date that has passed.
     */
    public function isLate(): bool
    {
        return $this->status->isReceivable() && $this->delivery_on?->lt(today()) === true;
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
        return route('procurement.orders.show', [$this->loadMissing('project')->project, $this->id], absolute: false);
    }

    public function canBeOpenedBy(User $user): bool
    {
        return $user->can('procurement.orders.view', $this->loadMissing('project')->project);
    }

    public function attachmentKinds(): array
    {
        return $this->type === PurchaseOrderType::Direct
            ? [AttachmentKind::Receipt, AttachmentKind::TaxInvoice, AttachmentKind::Photo, AttachmentKind::Calculation, AttachmentKind::Other]
            : [AttachmentKind::Quotation, AttachmentKind::TaxInvoice, AttachmentKind::Receipt, AttachmentKind::Calculation, AttachmentKind::Other];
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
        return $this->status !== PurchaseOrderStatus::Cancelled
            && $user->can('procurement.orders.manage', $this->loadMissing('project')->project);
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

    public function auditVisibleWith(): string
    {
        return 'internal-prices.view';
    }

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    protected function auditReferences(): array
    {
        return ['vendor_id' => [Vendor::class, 'name']];
    }

    /**
     * Status changes are recorded as submissions, decisions, and cancellations.
     *
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['project_id', 'number', 'type', 'status', 'subtotal', 'discount_total', 'tax_rate', 'tax_portion', 'tax_base'];
    }
}
