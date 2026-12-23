<?php

namespace App\Core\Support\Rules;

use App\Core\Support\IndonesianNumber;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Accepts a number written the Indonesian way, within a range and a number of decimals.
 */
final readonly class IndonesianDecimal implements ValidationRule
{
    public function __construct(
        private string $min = '0',
        private string $max = '9999999999999.99',
        private int $decimals = 2,
        private bool $exclusiveMin = false,
    ) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $parsed = is_string($value) ? IndonesianNumber::parse($value) : null;

        if ($parsed === null) {
            $fail('Tulis angka seperti 1.250.000 atau 12,5.');

            return;
        }

        $number = BigDecimal::of($parsed);

        if ($number->getScale() > $this->decimals) {
            $fail($this->decimals === 0 ? 'Tulis angka bulat.' : "Paling banyak {$this->decimals} angka di belakang koma.");
        } elseif ($this->exclusiveMin && $number->isLessThanOrEqualTo($this->min)) {
            $fail('Harus lebih dari '.IndonesianNumber::format($this->min).'.');
        } elseif ($number->isLessThan($this->min)) {
            $fail('Paling sedikit '.IndonesianNumber::format($this->min).'.');
        } elseif ($number->isGreaterThan($this->max)) {
            $fail('Paling banyak '.IndonesianNumber::format($this->max).'.');
        }
    }
}
