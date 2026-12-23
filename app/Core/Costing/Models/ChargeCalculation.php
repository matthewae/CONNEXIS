<?php

namespace App\Core\Costing\Models;

use App\Core\Pricing\PricingMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * How a client price followed from a cost. Only the company may read this.
 *
 * @property int $id
 * @property int $cost_entry_id
 * @property int $charge_entry_id
 * @property int $pricing_rule_id
 * @property PricingMethod $applied_method
 * @property string $applied_value the margin as it was, also after the rule has changed
 * @property int $created_by
 * @property Carbon $created_at
 * @property-read CostEntry $cost
 * @property-read ChargeEntry $charge
 */
#[Fillable(['cost_entry_id', 'charge_entry_id', 'pricing_rule_id', 'applied_method', 'applied_value', 'created_by'])]
class ChargeCalculation extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'applied_method' => PricingMethod::class,
            'applied_value' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<CostEntry, $this>
     */
    public function cost(): BelongsTo
    {
        return $this->belongsTo(CostEntry::class, 'cost_entry_id');
    }

    /**
     * @return BelongsTo<ChargeEntry, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(ChargeEntry::class, 'charge_entry_id');
    }
}
