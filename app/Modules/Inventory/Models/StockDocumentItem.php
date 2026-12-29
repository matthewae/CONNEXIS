<?php

namespace App\Modules\Inventory\Models;

use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Unit;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For an adjustment the quantity is what was counted, and expected_quantity what the book said then.
 *
 * @property int $id
 * @property int $stock_document_id
 * @property int $item_id
 * @property int $unit_id
 * @property string $unit_factor base units in one entered unit
 * @property string $quantity as entered
 * @property string $base_quantity
 * @property ?string $expected_quantity in base units
 * @property ?string $unit_cost internal price per base unit, only for opening stock
 * @property ?string $notes
 * @property-read StockDocument $document
 * @property-read Item $item
 * @property-read Unit $unit
 */
#[Fillable(['item_id', 'unit_id', 'unit_factor', 'quantity', 'base_quantity', 'expected_quantity', 'unit_cost', 'notes'])]
class StockDocumentItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_factor' => 'decimal:4',
            'quantity' => 'decimal:4',
            'base_quantity' => 'decimal:4',
            'expected_quantity' => 'decimal:4',
            'unit_cost' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<StockDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(StockDocument::class, 'stock_document_id');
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
     * What the count found more, or less when negative, than the book.
     */
    public function difference(): BigDecimal
    {
        return BigDecimal::of($this->base_quantity)->minus($this->expected_quantity ?? '0');
    }
}
