<?php

namespace App\Modules\Procurement\Models;

use App\Core\Catalog\Models\Item;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quantities are in the unit of the purchase, except base_quantity.
 *
 * @property int $id
 * @property int $goods_receipt_id
 * @property int $purchase_order_item_id
 * @property int $item_id
 * @property string $quantity accepted
 * @property string $base_quantity accepted, in the base unit of the item
 * @property string $rejected_quantity
 * @property ?string $rejection_reason
 * @property ?string $total_cost internal cost of the accepted quantity, known once the receipt is final
 * @property-read GoodsReceipt $receipt
 * @property-read PurchaseOrderItem $orderItem
 * @property-read Item $item
 */
#[Fillable(['purchase_order_item_id', 'item_id', 'quantity', 'base_quantity', 'rejected_quantity', 'rejection_reason', 'total_cost'])]
class GoodsReceiptItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'base_quantity' => 'decimal:4',
            'rejected_quantity' => 'decimal:4',
            'total_cost' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<GoodsReceipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    /**
     * @return BelongsTo<PurchaseOrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'purchase_order_item_id');
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
