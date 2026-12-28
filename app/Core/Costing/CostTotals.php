<?php

namespace App\Core\Costing;

use Brick\Math\BigDecimal;

/**
 * Costs added up, with what the client pays for them.
 */
final readonly class CostTotals
{
    /**
     * @param  BigDecimal  $charged  costs behind the price for the client
     * @param  BigDecimal  $carried  costs that the company carries itself, such as lost stock
     * @param  int  $unpriced  costs that the client should pay but that have no price yet
     */
    private function __construct(
        public BigDecimal $charged,
        public BigDecimal $carried,
        public BigDecimal $price,
        public int $unpriced,
    ) {}

    /**
     * @param  iterable<array-key, array<string, mixed>|object>  $rows  with is_chargeable, total_cost, total_price, and unpriced
     */
    public static function of(iterable $rows): self
    {
        $charged = $carried = $price = BigDecimal::zero();
        $unpriced = 0;

        foreach ($rows as $row) {
            $row = (array) $row;
            $row['is_chargeable'] ? $charged = $charged->plus((string) $row['total_cost']) : $carried = $carried->plus((string) $row['total_cost']);
            $price = $price->plus((string) ($row['total_price'] ?? 0));
            $unpriced += (int) $row['unpriced'];
        }

        return new self($charged, $carried, $price, $unpriced);
    }

    public function cost(): BigDecimal
    {
        return $this->charged->plus($this->carried);
    }

    /**
     * What is left for the company, or null as long as a price is missing.
     */
    public function difference(): ?BigDecimal
    {
        return $this->unpriced > 0 ? null : $this->price->minus($this->cost());
    }
}
