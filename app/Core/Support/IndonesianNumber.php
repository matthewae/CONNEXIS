<?php

namespace App\Core\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Reads and writes numbers the Indonesian way: a dot between thousands and a comma before decimals.
 *
 * Values stay strings from the form to the database, because floats lose rupiah on large amounts.
 */
final class IndonesianNumber
{
    private const PATTERN = '/^(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d+))?$/';

    /**
     * The number as a plain decimal such as "1250000.50", or null when the text is not a number.
     */
    public static function parse(string $text): ?string
    {
        $text = trim(preg_replace('/^Rp\.?\s*/i', '', trim($text)) ?? '');

        if (preg_match(self::PATTERN, $text) !== 1) {
            return null;
        }

        return str_replace(['.', ','], ['', '.'], $text);
    }

    /**
     * Decimals are written only when they are not zero.
     */
    public static function format(string|int|float|BigDecimal $value, int $maxDecimals = 4): string
    {
        $decimal = BigDecimal::of((string) $value)->toScale($maxDecimals, RoundingMode::HalfUp)->strippedOfTrailingZeros();

        [$whole, $fraction] = [...explode('.', (string) $decimal->abs()), ''];
        $grouped = strrev(implode('.', str_split(strrev($whole), 3)));

        return ($decimal->isNegative() ? '-' : '').$grouped.($fraction === '' ? '' : ','.$fraction);
    }

    public static function rupiah(string|int|float|BigDecimal $value): string
    {
        return 'Rp'.self::format($value, 2);
    }
}
