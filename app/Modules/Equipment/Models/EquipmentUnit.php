<?php

namespace App\Modules\Equipment\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Catalog\Models\Item;
use App\Core\Projects\Models\Project;
use App\Modules\Equipment\Database\Factories\EquipmentUnitFactory;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Equipment\UnitStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One piece of equipment that is used again and again, owned or rented.
 *
 * Its place, status, condition, and holder change only through a movement. What it was bought for is
 * an internal price: check internal-prices.view before passing it to a screen.
 *
 * @property int $id
 * @property string $code
 * @property int $item_id
 * @property Ownership $ownership
 * @property ?int $equipment_rental_item_id
 * @property ?int $goods_receipt_item_id
 * @property ?string $serial_number
 * @property ?string $description brand, type, or year
 * @property ?Carbon $acquired_on
 * @property ?string $acquisition_cost
 * @property ?int $project_id null while it lies in the store of the company
 * @property UnitStatus $status
 * @property UnitCondition $condition
 * @property ?string $holder_name who uses it now
 * @property ?Carbon $due_on when the holder should bring it back
 * @property ?string $notes
 * @property int $created_by
 * @property-read Item $item
 * @property-read ?Project $project
 * @property-read ?EquipmentRentalItem $rentalItem
 * @property-read Collection<int, EquipmentMovementItem> $movementItems
 * @property-read Collection<int, EquipmentStay> $stays
 */
#[Fillable([
    'code', 'item_id', 'ownership', 'equipment_rental_item_id', 'goods_receipt_item_id', 'serial_number', 'description', 'acquired_on',
    'acquisition_cost', 'project_id', 'status', 'condition', 'holder_name', 'due_on', 'notes', 'created_by',
])]
#[UseFactory(EquipmentUnitFactory::class)]
class EquipmentUnit extends Model
{
    /** @use HasFactory<EquipmentUnitFactory> */
    use HasFactory, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ownership' => Ownership::class,
            'acquired_on' => 'date',
            'acquisition_cost' => 'decimal:2',
            'status' => UnitStatus::class,
            'condition' => UnitCondition::class,
            'due_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<EquipmentRentalItem, $this>
     */
    public function rentalItem(): BelongsTo
    {
        return $this->belongsTo(EquipmentRentalItem::class, 'equipment_rental_item_id');
    }

    /**
     * @return HasMany<EquipmentMovementItem, $this>
     */
    public function movementItems(): HasMany
    {
        return $this->hasMany(EquipmentMovementItem::class);
    }

    /**
     * Every period in a project.
     *
     * @return HasMany<EquipmentStay, $this>
     */
    public function stays(): HasMany
    {
        return $this->hasMany(EquipmentStay::class);
    }

    /**
     * @return HasMany<EquipmentUsage, $this>
     */
    public function usages(): HasMany
    {
        return $this->hasMany(EquipmentUsage::class);
    }

    public function isOverdue(): bool
    {
        return $this->status === UnitStatus::InUse && $this->due_on?->lt(today()) === true;
    }

    public function auditLabel(): string
    {
        return $this->loadMissing('item')->item->name." ({$this->code})";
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
        return ['item_id' => [Item::class, 'name']];
    }

    /**
     * Movements tell where a unit went and why, and the purchase price has its own permission.
     *
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['code', 'project_id', 'status', 'condition', 'holder_name', 'due_on', 'equipment_rental_item_id', 'goods_receipt_item_id', 'acquisition_cost'];
    }
}
