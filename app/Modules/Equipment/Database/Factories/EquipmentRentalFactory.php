<?php

namespace App\Modules\Equipment\Database\Factories;

use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Vendor;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\RentalStatus;
use App\Modules\Procurement\Contracts\TaxMode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EquipmentRental>
 */
class EquipmentRentalFactory extends Factory
{
    protected $model = EquipmentRental::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => $this->faker->unique()->numerify('SEWA/####'),
            'project_id' => Project::factory()->withModules(),
            'vendor_id' => Vendor::factory(),
            'starts_on' => today()->subDays(10),
            'ends_on' => today()->addDays(20),
            'mobilization_cost' => '0',
            'subtotal' => '0',
            'tax_mode' => TaxMode::None,
            'tax_rate' => '12',
            'tax_portion' => '11/12',
            'tax_base' => '0',
            'tax_total' => '0',
            'grand_total' => '0',
            'status' => RentalStatus::Draft,
            'created_by' => User::factory(),
        ];
    }

    public function status(RentalStatus $status): self
    {
        return $this->state(['status' => $status]);
    }

    public function withLine(?Item $item = null, int $quantity = 1, string $rate = '1000000', RateBasis $basis = RateBasis::Day): self
    {
        return $this->afterCreating(function (EquipmentRental $rental) use ($item, $quantity, $rate, $basis): void {
            $rental->items()->create([
                'item_id' => ($item ?? Item::factory()->create(['tracking' => ItemTracking::Unit]))->id,
                'quantity' => $quantity,
                'duration' => '30',
                'rate' => $rate,
                'rate_basis' => $basis,
                'line_total' => '0',
            ]);
        });
    }
}
