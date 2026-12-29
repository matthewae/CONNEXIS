<?php

namespace App\Modules\Equipment\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Rent that was added to the costs of the project: one period of one line, or the transport of the
 * equipment when it has no line. A mistake is cancelled, never changed.
 *
 * @property int $id
 * @property int $equipment_rental_id
 * @property ?int $equipment_rental_item_id
 * @property ?int $equipment_movement_id the arrival that caused the transport
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string $quantity periods of all units together
 * @property string $proposed_quantity what the calendar or the hour meter said
 * @property string $amount quantity times rate
 * @property string $cost with the tax that the company cannot credit
 * @property ?string $notes
 * @property ?Carbon $cancelled_at
 * @property ?int $cancelled_by
 * @property ?string $cancel_reason
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read EquipmentRental $rental
 * @property-read ?EquipmentRentalItem $item
 * @property-read User $author
 */
#[Fillable([
    'equipment_rental_id', 'equipment_rental_item_id', 'equipment_movement_id', 'starts_on', 'ends_on', 'quantity', 'proposed_quantity',
    'amount', 'cost', 'notes', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'created_by',
])]
class EquipmentRentalCharge extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'quantity' => 'decimal:2',
            'proposed_quantity' => 'decimal:2',
            'amount' => 'decimal:2',
            'cost' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<EquipmentRental, $this>
     */
    public function rental(): BelongsTo
    {
        return $this->belongsTo(EquipmentRental::class, 'equipment_rental_id');
    }

    /**
     * @return BelongsTo<EquipmentRentalItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(EquipmentRentalItem::class, 'equipment_rental_item_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }
}
