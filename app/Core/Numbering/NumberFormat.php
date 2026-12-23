<?php

namespace App\Core\Numbering;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Checks a document number format. The required parts are what keeps every number unique.
 */
final class NumberFormat implements ValidationRule
{
    public const REQUIRED = ['{URUT}', '{JENIS}', '{PROYEK}', '{TAHUN}'];

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $missing = array_filter(self::REQUIRED, fn (string $part): bool => ! str_contains((string) $value, $part));

        if ($missing !== []) {
            $fail('Format harus memuat '.implode(', ', $missing).' supaya tidak ada nomor yang sama.');
        } elseif (preg_match('/[^A-Z0-9\-.\/{}]/', (string) $value) === 1) {
            $fail('Pakai huruf besar, angka, garis miring, titik, atau tanda hubung.');
        }
    }
}
