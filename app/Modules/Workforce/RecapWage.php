<?php

namespace App\Modules\Workforce;

use Brick\Math\BigDecimal;

/**
 * What the work on one line of a recap earns, before other additions and deductions.
 */
final readonly class RecapWage
{
    /**
     * @param  list<string>  $rates  daily rates that applied, more than one when the rate changed
     * @param  ?BigDecimal  $amount  null when a daily rate is missing
     */
    public function __construct(
        public array $rates,
        public ?BigDecimal $amount,
    ) {}

    /**
     * @param  iterable<array-key, self>  $wages
     */
    public static function sum(iterable $wages): self
    {
        [$rates, $amount] = [[], BigDecimal::zero()];

        foreach ($wages as $wage) {
            $rates = [...$rates, ...$wage->rates];
            $amount = $amount === null || $wage->amount === null ? null : $amount->plus($wage->amount);
        }

        return new self(array_values(array_unique($rates)), $amount);
    }
}
