<?php

namespace App\Modules\Logistics\Database\Factories;

use App\Core\Catalog\Models\Unit;
use App\Core\Catalog\Models\Vendor;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\Models\TransportType;
use App\Modules\Logistics\TransportStatus;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransportOrder>
 */
class TransportOrderFactory extends Factory
{
    protected $model = TransportOrder::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => $this->faker->unique()->numerify('ANGKUT/####'),
            'project_id' => Project::factory()->withModules(),
            'transport_type_id' => fn (): int => TransportType::query()->where('name', 'Buang tanah')->firstOrFail()->id,
            'vendor_id' => Vendor::factory(),
            'origin' => 'Lokasi proyek',
            'destination' => 'Lahan buangan',
            'transported_on' => today(),
            'responsible_name' => $this->faker->name(),
            'estimated_total' => '0',
            'status' => TransportStatus::Draft,
            'created_by' => User::factory(),
        ];
    }

    public function status(TransportStatus $status): self
    {
        return $this->state(['status' => $status]);
    }

    public function withLine(string $description = 'Tanah galian', string $quantity = '10', ?string $rate = '400000', string $unit = 'rit'): self
    {
        return $this->afterCreating(function (TransportOrder $order) use ($description, $quantity, $rate, $unit): void {
            $order->lines()->create([
                'description' => $description,
                'unit_id' => Unit::query()->where('symbol', $unit)->firstOrFail()->id,
                'planned_quantity' => $quantity,
                'rate' => $rate,
            ]);
            $order->updateQuietly(['estimated_total' => (string) BigDecimal::of($order->estimated_total)->plus(BigDecimal::of($quantity)->multipliedBy($rate ?? '0'))]);
        });
    }
}
