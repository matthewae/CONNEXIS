<?php

namespace App\Modules\Inventory\Models;

use App\Core\Catalog\Models\Item;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stock on hand, kept so that it can be locked and read quickly. Only StockWriter changes quantity
 * and value, always together with a movement. The movements are the truth.
 *
 * @property int $id
 * @property int $warehouse_id
 * @property int $item_id
 * @property string $quantity
 * @property string $value internal cost of the whole quantity
 * @property ?string $minimum_quantity
 * @property-read Warehouse $warehouse
 * @property-read Item $item
 */
#[Fillable(['warehouse_id', 'item_id', 'minimum_quantity'])]
class StockBalance extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['quantity' => '0', 'value' => '0'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'value' => 'decimal:2',
            'minimum_quantity' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function isLow(): bool
    {
        return $this->minimum_quantity !== null && BigDecimal::of($this->quantity)->isLessThanOrEqualTo($this->minimum_quantity);
    }

    /**
     * Internal cost of a part of this stock. The last unit takes whatever is left of the value, so
     * that rounding never leaves a value without goods.
     */
    public function valueOf(BigDecimal $quantity): BigDecimal
    {
        $onHand = BigDecimal::of($this->quantity);

        return $quantity->isGreaterThanOrEqualTo($onHand)
            ? BigDecimal::of($this->value)
            : BigDecimal::of($this->value)->multipliedBy($quantity)->dividedBy($onHand, 2, RoundingMode::HalfUp);
    }
}
