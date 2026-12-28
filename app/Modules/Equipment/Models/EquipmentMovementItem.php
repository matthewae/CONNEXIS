<?php

namespace App\Modules\Equipment\Models;

use App\Modules\Equipment\UnitCondition;
use App\Modules\Equipment\UnitStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One unit in a movement, with what it was like before, so that a mistake can be taken back.
 *
 * @property int $id
 * @property int $equipment_movement_id
 * @property int $equipment_unit_id
 * @property ?UnitStatus $status_before null when the unit was registered here
 * @property ?UnitCondition $condition_before
 * @property ?string $holder_before
 * @property ?Carbon $due_before
 * @property UnitCondition $condition_after
 * @property ?string $notes
 * @property-read EquipmentMovement $movement
 * @property-read EquipmentUnit $unit
 */
#[Fillable(['equipment_unit_id', 'status_before', 'condition_before', 'holder_before', 'due_before', 'condition_after', 'notes'])]
class EquipmentMovementItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status_before' => UnitStatus::class,
            'condition_before' => UnitCondition::class,
            'due_before' => 'date',
            'condition_after' => UnitCondition::class,
        ];
    }

    /**
     * @return BelongsTo<EquipmentMovement, $this>
     */
    public function movement(): BelongsTo
    {
        return $this->belongsTo(EquipmentMovement::class, 'equipment_movement_id');
    }

    /**
     * @return BelongsTo<EquipmentUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(EquipmentUnit::class, 'equipment_unit_id');
    }
}
