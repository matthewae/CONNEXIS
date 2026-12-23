<?php

namespace Database\Factories;

use App\Core\Catalog\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    protected $model = Unit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $symbol = fake()->unique()->bothify('st-###??');

        return [
            'symbol' => $symbol,
            'name' => "Satuan {$symbol}",
        ];
    }
}
