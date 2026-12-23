<?php

namespace App\Modules\Procurement;

use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What each line of a purchase really costs: its own price, less its share of the discount on the
 * whole purchase, and with its share of the tax when the company cannot credit that tax.
 */
final class LineCosts
{
    /**
     * @return array<int, BigDecimal> per line of the purchase
     */
    public static function of(PurchaseOrder $order, bool $includesTax): array
    {
        $total = BigDecimal::of($order->grand_total)->minus($includesTax ? '0' : $order->tax_total);

        return self::divide($total, $order->items->mapWithKeys(fn (PurchaseOrderItem $line): array => [$line->id => $line->line_total])->all());
    }

    /**
     * Divide an amount in proportion to weights. The cents that rounding leaves over go to the parts
     * that lost most, so that the parts always add up to the amount.
     *
     * @param  array<int, string>  $weights
     * @return array<int, BigDecimal>
     */
    public static function divide(BigDecimal $total, array $weights): array
    {
        $sum = BigDecimal::sum(BigDecimal::zero(), ...array_values($weights));

        if ($sum->isZero()) {
            return array_map(fn (): BigDecimal => BigDecimal::zero()->toScale(2), $weights);
        }

        $parts = [];
        $lost = [];

        foreach ($weights as $key => $weight) {
            $exact = $total->multipliedBy($weight)->dividedBy($sum, 12, RoundingMode::Down);
            $parts[$key] = $exact->toScale(2, RoundingMode::Down);
            $lost[$key] = $exact->minus($parts[$key]);
        }

        uasort($lost, fn (BigDecimal $a, BigDecimal $b): int => $b->compareTo($a));
        $cents = $total->minus(BigDecimal::sum(BigDecimal::zero(), ...array_values($parts)))->multipliedBy(100)->toInt();

        foreach (array_slice(array_keys($lost), 0, $cents) as $key) {
            $parts[$key] = $parts[$key]->plus('0.01');
        }

        return $parts;
    }
}
