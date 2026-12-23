<?php

namespace App\Core\Costing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a client pays for something. It knows nothing about the cost behind it, so that a report for a
 * client cannot reach that cost from here. The link is kept in ChargeCalculation.
 *
 * @property int $id
 * @property int $project_id
 * @property string $module
 * @property ?int $item_id
 * @property string $description
 * @property Carbon $occurred_on
 * @property string $quantity negative when it takes back an earlier entry
 * @property string $unit_price
 * @property string $total_price
 * @property ?Carbon $replaced_at when a newer calculation took its place
 * @property Carbon $created_at
 */
#[Fillable(['project_id', 'module', 'item_id', 'description', 'occurred_on', 'quantity', 'unit_price', 'total_price', 'replaced_at'])]
class ChargeEntry extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:2',
            'total_price' => 'decimal:2',
            'replaced_at' => 'datetime',
        ];
    }

    /**
     * Prices that count. Replaced ones are kept as history only.
     *
     * @param  Builder<ChargeEntry>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->whereNull('replaced_at');
    }
}
