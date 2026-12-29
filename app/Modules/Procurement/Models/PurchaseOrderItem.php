<?php

namespace App\Modules\Procurement\Models;

use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Unit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Price and quantity are in the unit of the purchase. Stock counts in the base unit of the item.
 *
 * @property int $id
 * @property int $purchase_order_id
 * @property ?int $requisition_item_id
 * @property int $item_id
 * @property int $unit_id
 * @property string $unit_factor base units in one purchased unit
 * @property string $quantity
 * @property string $base_quantity
 * @property string $received_quantity accepted so far, in base units
 * @property string $unit_price
 * @property string $discount_rate in percent
 * @property string $line_total after the discount of the line
 * @property ?string $notes
 * @property-read PurchaseOrder $order
 * @property-read ?RequisitionItem $requisitionItem
 * @property-read Item $item
 * @property-read Unit $unit
 */
#[Fillable(['requisition_item_id', 'item_id', 'unit_id', 'unit_factor', 'quantity', 'base_quantity', 'unit_price', 'discount_rate', 'line_total', 'notes'])]
class PurchaseOrderItem extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['received_quantity' => '0'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_factor' => 'decimal:4',
            'quantity' => 'decimal:4',
            'base_quantity' => 'decimal:4',
            'received_quantity' => 'decimal:4',
            'unit_price' => 'decimal:2',
            'discount_rate' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    /**
     * @return BelongsTo<RequisitionItem, $this>
     */
    public function requisitionItem(): BelongsTo
    {
        return $this->belongsTo(RequisitionItem::class);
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
     * What the vendor still has to deliver, in base units.
     */
    public function outstandingBase(): BigDecimal
    {
        return BigDecimal::max(BigDecimal::zero(), BigDecimal::of($this->base_quantity)->minus($this->received_quantity));
    }

    /**
     * Convert base units to the unit of the purchase.
     */
    public function inPurchaseUnit(BigDecimal|string $baseQuantity): string
    {
        return (string) BigDecimal::of($baseQuantity)->dividedBy($this->unit_factor, 4, RoundingMode::HalfUp);
    }
}
