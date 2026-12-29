<?php

namespace App\Core\Pricing;

use App\Core\Support\IndonesianNumber;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How a client price follows from an internal cost.
 */
enum PricingMethod: string
{
    case Percentage = 'percentage';
    case FixedMarkup = 'fixed_markup';
    case FixedPrice = 'fixed_price';

    public function label(): string
    {
        return match ($this) {
            self::Percentage => 'Persen dari biaya',
            self::FixedMarkup => 'Tambahan tetap per satuan',
            self::FixedPrice => 'Harga tetap per satuan',
        };
    }

    public function format(string $value): string
    {
        return match ($this) {
            self::Percentage => IndonesianNumber::format($value).'%',
            self::FixedMarkup => 'Biaya + '.IndonesianNumber::rupiah($value),
            self::FixedPrice => IndonesianNumber::rupiah($value),
        };
    }

    /**
     * Client price for one unit.
     */
    public function apply(string $unitCost, string $value): string
    {
        $cost = BigDecimal::of($unitCost);

        $price = match ($this) {
            self::Percentage => $cost->plus($cost->multipliedBy($value)->dividedBy(100, 8, RoundingMode::HalfUp)),
            self::FixedMarkup => $cost->plus($value),
            self::FixedPrice => BigDecimal::of($value),
        };

        return (string) $price->toScale(2, RoundingMode::HalfUp);
    }
}
