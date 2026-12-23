<?php

namespace App\Modules\Procurement\Database\Factories;

use App\Core\Catalog\Models\Item;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\RequisitionItemStatus;
use App\Modules\Procurement\RequisitionStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Requisition>
 */
class RequisitionFactory extends Factory
{
    protected $model = Requisition::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fake()->unique()->bothify('###/PB/??????/I/2026'),
            'project_id' => Project::factory(),
            'requested_by' => User::factory(),
            'purpose' => fake()->words(3, true),
            'needed_on' => today()->addWeek(),
            'status' => RequisitionStatus::Draft,
        ];
    }

    /**
     * Add an item in its base unit.
     */
    public function withItem(?Item $item = null, string $quantity = '100'): static
    {
        return $this->afterCreating(function (Requisition $requisition) use ($item, $quantity): void {
            $item ??= Item::factory()->create();
            $requisition->items()->create([
                'item_id' => $item->id,
                'unit_id' => $item->unit_id,
                'unit_factor' => '1',
                'quantity' => $quantity,
                'approved_quantity' => $requisition->status->isEditable() ? null : $quantity,
                'status' => RequisitionItemStatus::Open,
            ]);
            $requisition->unsetRelation('items');
        });
    }

    public function approved(): static
    {
        return $this->state(['status' => RequisitionStatus::Approved]);
    }
}
