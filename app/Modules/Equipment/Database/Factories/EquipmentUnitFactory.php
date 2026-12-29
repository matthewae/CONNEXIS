<?php

namespace App\Modules\Equipment\Database\Factories;

use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentRentalItem;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Equipment\UnitStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<EquipmentUnit>
 */
class EquipmentUnitFactory extends Factory
{
    protected $model = EquipmentUnit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => sprintf('UNIT-%05d', $this->faker->unique()->numberBetween(10000, 99999)),
            'item_id' => Item::factory()->state(['tracking' => ItemTracking::Unit]),
            'ownership' => Ownership::Owned,
            'status' => UnitStatus::Available,
            'condition' => UnitCondition::Good,
            'acquired_on' => today()->subMonth(),
            'created_by' => User::factory(),
        ];
    }

    /**
     * Every unit starts with an arrival, on which its stay in a project depends.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (EquipmentUnit $unit): void {
            $movement = EquipmentMovement::query()->create([
                'number' => $this->faker->unique()->numerify('BAST/######'),
                'type' => MovementType::Register,
                'project_id' => $unit->project_id,
                'to_project_id' => $unit->project_id,
                'moved_on' => $unit->acquired_on,
                'created_by' => $unit->created_by,
            ]);
            $movement->items()->create(['equipment_unit_id' => $unit->id, 'condition_after' => $unit->condition]);

            if ($unit->project_id !== null) {
                $unit->stays()->create(['project_id' => $unit->project_id, 'starts_on' => $unit->acquired_on, 'opened_by' => $movement->id]);
            }
        });
    }

    public function in(Project $project, ?Carbon $since = null): self
    {
        return $this->for($project)->state(['acquired_on' => $since ?? today()->subMonth()]);
    }

    public function rented(EquipmentRentalItem $line): self
    {
        return $this->state(['ownership' => Ownership::Rented, 'item_id' => $line->item_id, 'equipment_rental_item_id' => $line->id]);
    }
}
