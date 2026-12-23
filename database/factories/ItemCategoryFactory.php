<?php

namespace Database\Factories;

use App\Core\Catalog\ItemKind;
use App\Core\Catalog\Models\ItemCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ItemCategory>
 */
class ItemCategoryFactory extends Factory
{
    protected $model = ItemCategory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->bothify('Kategori ###??'),
            'kind' => ItemKind::MainMaterial,
        ];
    }

    public function equipment(): static
    {
        return $this->state(['kind' => ItemKind::Equipment]);
    }
}
