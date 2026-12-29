<?php

namespace Database\Factories;

use App\Core\Catalog\Models\Vendor;
use App\Core\Catalog\VendorType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vendor>
 */
class VendorFactory extends Factory
{
    protected $model = Vendor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'type' => VendorType::Supplier,
            'is_active' => true,
        ];
    }
}
