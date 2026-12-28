<?php

namespace App\Modules\Workforce\Rules;

use App\Modules\Workforce\ClockTime;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class TimeOfDay implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ClockTime::parse($value) === null) {
            $fail('Tulis jam seperti 18.00.');
        }
    }
}
