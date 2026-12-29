<?php

namespace App\Core\Catalog\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Catalog\ItemKind;
use Database\Factories\ItemCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property ItemKind $kind
 */
#[Fillable(['name', 'kind'])]
#[UseFactory(ItemCategoryFactory::class)]
class ItemCategory extends Model
{
    /** @use HasFactory<ItemCategoryFactory> */
    use HasFactory, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ItemKind::class,
        ];
    }

    /**
     * @return HasMany<Item, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
