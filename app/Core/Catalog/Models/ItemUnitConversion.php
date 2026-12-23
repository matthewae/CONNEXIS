<?php

namespace App\Core\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A unit an item is bought in, for example 1 sak = 50 kg.
 *
 * @property int $id
 * @property int $item_id
 * @property int $unit_id
 * @property string $factor how many base units one of these contains
 * @property-read Item $item
 * @property-read Unit $unit
 */
#[Fillable(['unit_id', 'factor'])]
class ItemUnitConversion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'factor' => 'decimal:4',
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
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
