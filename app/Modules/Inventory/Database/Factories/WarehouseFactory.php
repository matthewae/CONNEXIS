<?php

namespace App\Modules\Inventory\Database\Factories;

use App\Core\Projects\Models\Project;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    protected $model = Warehouse::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => 'Gudang '.fake()->unique()->city(),
            'is_active' => true,
        ];
    }

    public function central(): static
    {
        return $this->state(['project_id' => null]);
    }
}
