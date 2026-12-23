<?php

namespace App\Modules\Workforce\Database\Factories;

use App\Modules\Workforce\Models\Position;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Position>
 */
class PositionFactory extends Factory
{
    protected $model = Position::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Tukang '.fake()->unique()->words(2, true),
            'is_active' => true,
        ];
    }
}
