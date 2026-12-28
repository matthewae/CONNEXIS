<?php

namespace App\Modules\Equipment\Models;

use App\Core\Approval\Approvable;
use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Catalog\Models\Vendor;
use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Concerns\HasAttachments;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Equipment\Database\Factories\EquipmentRentalFactory;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\RentalStatus;
use App\Modules\Procurement\Contracts\FulfilsRequests;
use App\Modules\Procurement\Contracts\TaxMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An agreement to rent equipment from one vendor for one project. Its amounts are an estimate of the
 * whole rent and internal prices: check internal-prices.view before passing them to a screen.
 *
 * @property int $id
 * @property string $number
 * @property int $project_id
 * @property int $vendor_id
 * @property Carbon $starts_on as agreed. The rent of a unit starts when it arrives.
 * @property Carbon $ends_on
 * @property ?string $delivery_address
 * @property ?string $terms
 * @property string $mobilization_cost bringing and fetching the equipment
 * @property string $subtotal
 * @property TaxMode $tax_mode
 * @property string $tax_rate in percent, as it was when the rental starts
 * @property string $tax_portion part of the price that is taxed, for example "11/12"
 * @property string $tax_base
 * @property string $tax_total
 * @property string $grand_total
 * @property RentalStatus $status
 * @property ?Carbon $reminded_on
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read Project $project
 * @property-read Vendor $vendor
 * @property-read User $author
 * @property-read Collection<int, EquipmentRentalItem> $items
 * @property-read Collection<int, EquipmentRentalCharge> $charges
 */
#[Fillable([
    'number', 'project_id', 'vendor_id', 'starts_on', 'ends_on', 'delivery_address', 'terms', 'mobilization_cost',
    'subtotal', 'tax_mode', 'tax_rate', 'tax_portion', 'tax_base', 'tax_total', 'grand_total', 'status', 'reminded_on', 'created_by',
])]
#[UseFactory(EquipmentRentalFactory::class)]
class EquipmentRental extends Model implements Approvable, Attachable, FulfilsRequests
{
    public const APPROVAL_TYPE = 'equipment-rental';

    /** @use HasFactory<EquipmentRentalFactory> */
    use HasAttachments, HasFactory, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'mobilization_cost' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tax_mode' => TaxMode::class,
            'tax_rate' => 'decimal:4',
            'tax_base' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'status' => RentalStatus::class,
            'reminded_on' => 'date',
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
     * @return HasMany<EquipmentRentalItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(EquipmentRentalItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<EquipmentRentalCharge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(EquipmentRentalCharge::class)->orderBy('id');
    }

    /**
     * The agreed period is over while the rental still runs.
     */
    public function isOverdue(): bool
    {
        return $this->status === RentalStatus::Running && $this->ends_on->lt(today());
    }

    /**
     * Equipment that has not arrived yet. Load the units of the items first.
     *
     * @return array<int, int> units per line, without lines that are complete
     */
    public function expected(): array
    {
        return array_filter($this->items->mapWithKeys(fn (EquipmentRentalItem $line): array => [$line->id => $line->quantity - $line->units->count()])->all());
    }

    public function approvalType(): string
    {
        return self::APPROVAL_TYPE;
    }

    public function approvalLabel(): string
    {
        return "Sewa alat {$this->number}";
    }

    public function approvalUrl(): string
    {
        return route('equipment.rentals.show', [$this->loadMissing('project')->project, $this->id], absolute: false);
    }

    public function canBeOpenedBy(User $user): bool
    {
        return $user->can(EquipmentAccess::VIEW_RENTALS, $this->loadMissing('project')->project);
    }

    public function attachmentKinds(): array
    {
        return [AttachmentKind::Quotation, AttachmentKind::Agreement, AttachmentKind::Receipt, AttachmentKind::TaxInvoice, AttachmentKind::Calculation, AttachmentKind::Other];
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
        return $this->status !== RentalStatus::Cancelled
            && $user->can(EquipmentAccess::MANAGE_RENTALS, $this->loadMissing('project')->project);
    }

    public function keepsAttachments(): bool
    {
        return ! $this->status->isEditable();
    }

    public function fulfilmentLabel(): string
    {
        return $this->number;
    }

    public function fulfilmentUrl(): string
    {
        return $this->approvalUrl();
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
        return EquipmentAccess::SEE_PRICES;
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
        return ['project_id', 'number', 'status', 'reminded_on', 'subtotal', 'tax_rate', 'tax_portion', 'tax_base'];
    }
}
