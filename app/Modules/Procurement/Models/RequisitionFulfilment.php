<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Procurement\Contracts\FulfilsRequests;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A requested item that another module delivers, for example with owned or rented equipment. Quantities
 * are in the base unit of the item.
 *
 * @property int $id
 * @property int $requisition_item_id
 * @property string $source_type
 * @property int $source_id
 * @property string $planned_quantity
 * @property string $fulfilled_quantity
 * @property-read RequisitionItem $requisitionItem
 * @property-read (Model&FulfilsRequests)|null $source
 */
#[Fillable(['requisition_item_id', 'source_type', 'source_id', 'planned_quantity', 'fulfilled_quantity'])]
class RequisitionFulfilment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['planned_quantity' => 'decimal:4', 'fulfilled_quantity' => 'decimal:4'];
    }

    /**
     * @return BelongsTo<RequisitionItem, $this>
     */
    public function requisitionItem(): BelongsTo
    {
        return $this->belongsTo(RequisitionItem::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
