<?php

namespace App\Modules\Procurement\Models;

use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Unit;
use App\Core\Support\IndonesianNumber;
use App\Modules\Procurement\RequisitionItemStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Quantities are in the unit of the request. Everything bought and received for it is compared in the
 * base unit of the item, because a purchase may use another unit.
 *
 * @property int $id
 * @property int $requisition_id
 * @property int $item_id
 * @property int $unit_id
 * @property string $unit_factor base units in one requested unit
 * @property string $quantity
 * @property ?string $approved_quantity
 * @property RequisitionItemStatus $status
 * @property ?string $notes
 * @property-read Requisition $requisition
 * @property-read Item $item
 * @property-read Unit $unit
 */
#[Fillable(['item_id', 'unit_id', 'unit_factor', 'quantity', 'approved_quantity', 'status', 'notes'])]
class RequisitionItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_factor' => 'decimal:4',
            'quantity' => 'decimal:4',
            'approved_quantity' => 'decimal:4',
            'status' => RequisitionItemStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Requisition, $this>
     */
    public function requisition(): BelongsTo
    {
        return $this->belongsTo(Requisition::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /**
     * The approved quantity in base units.
     */
    public function approvedBase(): BigDecimal
    {
        return BigDecimal::of($this->approved_quantity ?? '0')->multipliedBy($this->unit_factor)->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * Write a quantity in base units the way this request counts.
     */
    public function inRequestedUnit(BigDecimal $baseQuantity): string
    {
        return IndonesianNumber::format($baseQuantity->dividedBy($this->unit_factor, 4, RoundingMode::HalfUp)).' '.$this->unit->symbol;
    }
}
