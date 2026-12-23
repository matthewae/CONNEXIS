<?php

namespace App\Modules\Procurement;

use Brick\Math\BigDecimal;

/**
 * How far one requested item is, in base units.
 */
final readonly class LineProgress
{
    public function __construct(
        public BigDecimal $approved,
        public BigDecimal $ordered,
        public BigDecimal $received,
    ) {}

    /**
     * What may still be ordered.
     */
    public function remaining(): BigDecimal
    {
        return BigDecimal::max(BigDecimal::zero(), $this->approved->minus($this->ordered));
    }

    public function isFulfilled(): bool
    {
        return $this->approved->isPositive() && $this->received->isGreaterThanOrEqualTo($this->approved);
    }

    /**
     * Ordered, but not delivered yet.
     */
    public function isOnItsWay(): bool
    {
        return $this->ordered->isGreaterThan($this->received);
    }
}
