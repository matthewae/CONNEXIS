<?php

namespace App\Core\Costing;

use App\Core\Costing\Models\ChargeCalculation;
use App\Core\Costing\Models\ChargeEntry;
use App\Core\Costing\Models\CostEntry;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingRules;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Gives a cost its client price. Call it inside a transaction.
 *
 * A cost without a margin gets no price at all, because a price of zero or a price equal to the cost
 * would look finished to whoever prints the report.
 */
final class ChargeWriter
{
    /** @var array<string, ?PricingRule> */
    private array $rules = [];

    public function __construct(private readonly PricingRules $pricing) {}

    /**
     * What takes back an earlier cost follows the price of that cost, whatever the margin is today.
     */
    public function price(User $actor, CostEntry $cost): ?ChargeCalculation
    {
        if (! $cost->is_chargeable) {
            return null;
        }

        $earlier = $cost->reverses_id === null ? null : $this->earlierPrice($actor, $cost->reverses_id);
        $rule = $cost->reverses_id === null ? $this->ruleFor($cost) : null;

        if ($earlier === null && $rule?->method === null) {
            return null;
        }

        $unitPrice = $earlier->charge->unit_price ?? $rule->method->apply($cost->unit_cost, (string) $rule->value);

        $charge = ChargeEntry::query()->create([
            'project_id' => $cost->project_id,
            'module' => $cost->module,
            'item_id' => $cost->item_id,
            'description' => $earlier->charge->description ?? $cost->description,
            'occurred_on' => $cost->occurred_on,
            'quantity' => $cost->quantity,
            'unit_price' => $unitPrice,
            'total_price' => (string) $this->total($cost, $unitPrice, $earlier),
        ]);

        return ChargeCalculation::query()->create([
            'cost_entry_id' => $cost->id,
            'charge_entry_id' => $charge->id,
            'pricing_rule_id' => $earlier->pricing_rule_id ?? $rule->id,
            'applied_method' => $earlier->applied_method ?? $rule->method,
            'applied_value' => $earlier->applied_value ?? $rule->value,
            'created_by' => $actor->id,
        ]);
    }

    private function earlierPrice(User $actor, int $costId): ?ChargeCalculation
    {
        return $this->currentOf($costId) ?? $this->price($actor, CostEntry::query()->findOrFail($costId));
    }

    private function currentOf(int $costId): ?ChargeCalculation
    {
        return ChargeCalculation::query()
            ->where('cost_entry_id', $costId)
            ->whereHas('charge', fn ($query) => $query->whereNull('replaced_at'))
            ->with('charge')
            ->first();
    }

    /**
     * Whoever takes back the last part receives what is left, so that rounding leaves nothing behind.
     */
    private function total(CostEntry $cost, string $unitPrice, ?ChargeCalculation $earlier): BigDecimal
    {
        $total = BigDecimal::of($cost->quantity)->multipliedBy($unitPrice)->toScale(2, RoundingMode::HalfUp);

        if ($earlier === null) {
            return $total;
        }

        $others = ChargeCalculation::query()
            ->whereHas('cost', fn ($query) => $query->where('reverses_id', $cost->reverses_id)->whereKeyNot($cost->id))
            ->whereHas('charge', fn ($query) => $query->whereNull('replaced_at'))
            ->with('charge')
            ->get()
            ->push($earlier);
        $sum = fn (string $column): BigDecimal => $others->reduce(
            fn (BigDecimal $sum, ChargeCalculation $other): BigDecimal => $sum->plus($other->charge->{$column}),
            BigDecimal::zero(),
        );

        return $sum('quantity')->plus($cost->quantity)->isZero() ? $sum('total_price')->negated() : $total;
    }

    private function ruleFor(CostEntry $cost): ?PricingRule
    {
        $key = "{$cost->project_id}-{$cost->module}-{$cost->item_id}-{$cost->occurred_on->toDateString()}";

        if (! array_key_exists($key, $this->rules)) {
            $cost->loadMissing('project', 'item');
            $this->rules[$key] = $this->pricing->resolve($cost->project, $cost->module, $cost->item, $cost->occurred_on);
        }

        return $this->rules[$key];
    }
}
