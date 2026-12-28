<?php

namespace App\Modules\Logistics\Models;

use App\Core\Catalog\Models\Unit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One load of an order. Paying per trip, per volume, or per piece is always a quantity times a rate, only
 * in another unit.
 *
 * @property int $id
 * @property int $transport_order_id
 * @property string $description what is moved. Clients read it too.
 * @property int $unit_id
 * @property string $planned_quantity
 * @property ?string $actual_quantity
 * @property ?string $rate for one unit, null until someone who knows rates has entered it
 * @property ?string $total what the real quantity costs
 * @property-read TransportOrder $order
 * @property-read Unit $unit
 */
#[Fillable(['description', 'unit_id', 'planned_quantity', 'actual_quantity', 'rate', 'total'])]
class TransportLine extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'planned_quantity' => 'decimal:4',
            'actual_quantity' => 'decimal:4',
            'rate' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<TransportOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(TransportOrder::class, 'transport_order_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
