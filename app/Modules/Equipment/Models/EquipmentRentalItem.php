<?php

namespace App\Modules\Equipment\Models;

use App\Core\Catalog\Models\Item;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\UnitStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One kind of equipment in a rental.
 *
 * @property int $id
 * @property int $equipment_rental_id
 * @property ?int $requisition_item_id the request it is for
 * @property int $item_id
 * @property int $quantity units
 * @property string $duration periods per unit that were estimated
 * @property string $rate for one unit and one period
 * @property RateBasis $rate_basis
 * @property string $line_total
 * @property ?Carbon $charged_until the rent up to and including this day is in the project costs
 * @property ?string $notes
 * @property-read EquipmentRental $rental
 * @property-read Item $item
 */
#[Fillable(['requisition_item_id', 'item_id', 'quantity', 'duration', 'rate', 'rate_basis', 'line_total', 'charged_until', 'notes'])]
class EquipmentRentalItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration' => 'decimal:2',
            'rate' => 'decimal:2',
            'rate_basis' => RateBasis::class,
            'line_total' => 'decimal:2',
            'charged_until' => 'date',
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
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Units that arrived for this line.
     *
     * @return HasMany<EquipmentUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(EquipmentUnit::class)->where('status', '!=', UnitStatus::Cancelled)->orderBy('id');
    }
}
