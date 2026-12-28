<?php

namespace App\Modules\Procurement\Contracts;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * The amounts of a purchase or a rental. The form shows the same calculation while typing, see resources/js/line-items.js.
 *
 * Every line is rounded to two decimals, and tax to whole rupiah.
 */
final readonly class PurchaseTotals
{
    /**
     * @param  list<string>  $lineTotals  after the discount of the line, before the discount of the purchase
     */
    private function __construct(
        public array $lineTotals,
        public string $subtotal,
        public string $discountTotal,
        public string $taxBase,
        public string $taxTotal,
        public string $grandTotal,
    ) {}

    /**
     * @param  list<array{quantity: string, unit_price: string, discount_rate: string}>  $lines
     * @param  string  $discountAmount  discount on the whole purchase
     * @param  string  $taxRate  in percent
     * @param  string  $taxPortion  part of the price that is taxed, for example "11/12"
     */
    public static function calculate(array $lines, string $discountAmount, TaxMode $taxMode, string $taxRate, string $taxPortion): self
    {
        $subtotal = BigDecimal::zero();
        $lineTotals = [];

        foreach ($lines as $line) {
            $gross = BigDecimal::of($line['quantity'])->multipliedBy($line['unit_price'])->toScale(2, RoundingMode::HalfUp);
            $discount = $gross->multipliedBy($line['discount_rate'])->dividedBy(100, 2, RoundingMode::HalfUp);
            $subtotal = $subtotal->plus($gross);
            $lineTotals[] = $gross->minus($discount);
        }

        $total = BigDecimal::sum(BigDecimal::zero(), ...$lineTotals)->minus($discountAmount);
        $rate = BigRational::of($taxRate)->dividedBy(100)->multipliedBy($taxPortion);
        $tax = match ($taxMode) {
            TaxMode::None => BigDecimal::zero(),
            TaxMode::Exclusive => $rate->multipliedBy($total)->toScale(0, RoundingMode::HalfUp),
            TaxMode::Inclusive => $rate->multipliedBy($total)->dividedBy($rate->plus(1))->toScale(0, RoundingMode::HalfUp),
        };
        $beforeTax = $taxMode === TaxMode::Inclusive ? $total->minus($tax) : $total;

        return new self(
            array_map(fn (BigDecimal $amount): string => (string) $amount->toScale(2), $lineTotals),
            (string) $subtotal->toScale(2),
            (string) $subtotal->minus($total)->toScale(2),
            (string) ($taxMode === TaxMode::None ? BigDecimal::zero() : BigRational::of($taxPortion)->multipliedBy($beforeTax)->toScale(0, RoundingMode::HalfUp))->toScale(2),
            (string) $tax->toScale(2),
            (string) $beforeTax->plus($tax)->toScale(2),
        );
    }
}
