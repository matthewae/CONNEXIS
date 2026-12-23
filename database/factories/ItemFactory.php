<?php

namespace Database\Factories;

use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemCategory;
use App\Core\Catalog\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    protected $model = Item::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('BRG-####??'),
            'name' => fake()->words(3, true),
            'item_category_id' => ItemCategory::factory(),
            'unit_id' => Unit::factory(),
            'tracking' => ItemTracking::Quantity,
            'specification' => null,
            'is_active' => true,
        ];
    }
}
