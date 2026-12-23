<?php

namespace App\Modules\Inventory\Models;

use App\Core\Catalog\Models\Item;
use App\Modules\Inventory\Contracts\MovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One line of the stock book. Movements are only added. A mistake is corrected with a movement in the
 * opposite direction that refers to the wrong one.
 *
 * @property int $id
 * @property int $warehouse_id
 * @property int $item_id
 * @property int $project_id
 * @property MovementType $type
 * @property string $quantity_in in the base unit of the item
 * @property string $quantity_out in the base unit of the item
 * @property string $unit_cost
 * @property string $value internal cost of the moved quantity, always positive
 * @property Carbon $occurred_on
 * @property string $source_type
 * @property int $source_id
 * @property string $reference_number
 * @property ?int $vendor_id
 * @property ?string $description
 * @property ?int $reverses_id
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read Warehouse $warehouse
 * @property-read Item $item
 */
#[Fillable([
    'warehouse_id', 'item_id', 'project_id', 'type', 'quantity_in', 'quantity_out', 'unit_cost', 'value', 'occurred_on',
    'source_type', 'source_id', 'reference_number', 'vendor_id', 'description', 'reverses_id', 'created_by',
])]
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A stock movement never changes. Write a reversal.'));
        static::deleting(fn () => throw new LogicException('A stock movement is never deleted. Write a reversal.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'quantity_in' => 'decimal:4',
            'quantity_out' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'value' => 'decimal:2',
            'occurred_on' => 'date',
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
}
