<?php

namespace App\Core\Catalog\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Catalog\ItemTracking;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A material or a kind of equipment. Prices live elsewhere, because not everyone may see them.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int $item_category_id
 * @property int $unit_id
 * @property ItemTracking $tracking
 * @property ?string $specification
 * @property bool $is_active
 * @property-read ItemCategory $category
 * @property-read Unit $unit
 * @property-read Collection<int, ItemUnitConversion> $conversions
 */
#[Fillable(['code', 'name', 'item_category_id', 'unit_id', 'tracking', 'specification', 'is_active'])]
#[UseFactory(ItemFactory::class)]
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tracking' => ItemTracking::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ItemCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    /**
     * The base unit. Stock and prices are always counted in this unit.
     *
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return HasMany<ItemUnitConversion, $this>
     */
    public function conversions(): HasMany
    {
        return $this->hasMany(ItemUnitConversion::class);
    }

    /**
     * Internal reference prices. Check the internal-prices permission before loading them.
     *
     * @return HasMany<ItemPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ItemPrice::class);
    }

    /**
     * How many base units one of the given unit contains, or null when the item is not sold in that unit.
     */
    public function factorOf(int $unitId): ?string
    {
        return $unitId === $this->unit_id
            ? '1.0000'
            : $this->conversions->firstWhere('unit_id', $unitId)?->factor;
    }

    public function auditLabel(): string
    {
        return "{$this->name} ({$this->code})";
    }

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    protected function auditReferences(): array
    {
        return [
            'item_category_id' => [ItemCategory::class, 'name'],
            'unit_id' => [Unit::class, 'symbol'],
        ];
    }
}
