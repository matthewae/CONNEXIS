<?php

namespace App\Modules\Equipment\Actions;

use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentStay;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Equipment\UnitStatus;
use Illuminate\Support\Carbon;

/**
 * Writes what happened to units and brings the units and their stays in line with it. The caller has
 * opened a transaction, checked permissions, and locked the units.
 */
final class MovementWriter
{
    public const UNIT_PREFIX = 'UNIT';

    public function __construct(private readonly DocumentNumberer $numberer) {}

    /**
     * @param  ?Project  $from  null for the store of the company
     * @param  array{handed_by?: ?string, received_by?: ?string, due_on?: ?Carbon, notes?: ?string}  $details
     */
    public function open(User $actor, MovementType $type, ?Project $from, ?Project $to, Carbon $on, array $details = []): EquipmentMovement
    {
        $project = $to ?? $from;

        return EquipmentMovement::query()->create([
            ...$details,
            'number' => $project === null
                ? $this->numberer->nextCode($type->numberCode())
                : $this->numberer->next($type->numberCode(), $project, $on),
            'type' => $type,
            'project_id' => $project?->id,
            'from_project_id' => $from?->id,
            'to_project_id' => $to?->id,
            'moved_on' => $on,
            'created_by' => $actor->id,
        ]);
    }

    /**
     * Put new units on the list, one by one.
     *
     * @param  non-empty-list<array{item_id: int, serial_number?: ?string, description?: ?string, condition?: UnitCondition, acquisition_cost?: ?string, goods_receipt_item_id?: int, equipment_rental_item_id?: int, notes?: ?string}>  $units
     * @param  array{handed_by?: ?string, received_by?: ?string, notes?: ?string}  $details
     */
    public function register(User $actor, ?Project $project, Carbon $on, Ownership $ownership, array $units, array $details = []): EquipmentMovement
    {
        $movement = $this->open($actor, MovementType::Register, null, $project, $on, $details);

        foreach ($units as $attributes) {
            $unit = EquipmentUnit::query()->create([
                'condition' => UnitCondition::Good,
                ...$attributes,
                'code' => $this->numberer->nextCode(self::UNIT_PREFIX),
                'ownership' => $ownership,
                'acquired_on' => $on,
                'project_id' => $project?->id,
                'status' => UnitStatus::Available,
                'created_by' => $actor->id,
            ]);
            $movement->items()->create(['equipment_unit_id' => $unit->id, 'condition_after' => $unit->condition]);
            $this->startStay($movement, $unit);
        }

        return $movement;
    }

    /**
     * Let the movement take effect on a unit that already exists.
     */
    public function move(EquipmentMovement $movement, EquipmentUnit $unit, UnitCondition $condition, ?string $notes = null): void
    {
        $type = $movement->type;
        $movement->items()->create([
            'equipment_unit_id' => $unit->id,
            'status_before' => $unit->status,
            'condition_before' => $unit->condition,
            'holder_before' => $unit->holder_name,
            'due_before' => $unit->due_on,
            'condition_after' => $condition,
            'notes' => $notes,
        ]);

        $wasOnSite = $unit->status !== UnitStatus::Lost;
        $isLeaving = ! $type->keepsUnitOnSite() || $movement->from_project_id !== $movement->to_project_id;

        if ($wasOnSite && $isLeaving) {
            EquipmentStay::query()->whereBelongsTo($unit, 'unit')->whereNull('ends_on')
                ->update(['ends_on' => $movement->moved_on, 'closed_by' => $movement->id]);
        }

        $unit->update([
            'status' => $type->endsAs(),
            'condition' => $condition,
            'project_id' => $type->endsAs()->isActive() ? $movement->to_project_id : null,
            'holder_name' => $type === MovementType::Issue ? $movement->received_by : null,
            'due_on' => $type === MovementType::Issue ? $movement->due_on : null,
        ]);

        if ($type->keepsUnitOnSite() && ($isLeaving || ! $wasOnSite)) {
            $this->startStay($movement, $unit);
        }
    }

    /**
     * Put everything back as it was before the movement, which must be the latest one of its units.
     */
    public function undo(User $actor, EquipmentMovement $movement, string $reason): void
    {
        EquipmentStay::query()->where('opened_by', $movement->id)->delete();
        EquipmentStay::query()->where('closed_by', $movement->id)->update(['ends_on' => null, 'closed_by' => null]);

        foreach ($movement->items()->with('unit')->get() as $line) {
            $line->unit->update($line->status_before === null
                ? ['status' => UnitStatus::Cancelled, 'project_id' => null]
                : [
                    'status' => $line->status_before,
                    'condition' => $line->condition_before ?? $line->unit->condition,
                    'project_id' => $movement->from_project_id,
                    'holder_name' => $line->holder_before,
                    'due_on' => $line->due_before,
                ]);
        }

        $movement->update(['cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => $reason]);
        $movement->recordAudit('voided', note: $reason);
    }

    private function startStay(EquipmentMovement $movement, EquipmentUnit $unit): void
    {
        if ($movement->to_project_id !== null) {
            $unit->stays()->create(['project_id' => $movement->to_project_id, 'starts_on' => $movement->moved_on, 'opened_by' => $movement->id]);
        }
    }
}
