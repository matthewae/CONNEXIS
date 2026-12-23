<?php

namespace App\Modules\Workforce;

use Illuminate\Support\Carbon;

final class WorkDate
{
    /**
     * Reads a date from an address, or null when there is no such day. PHP itself turns February 31 into March 3.
     */
    public static function parse(string $value): ?Carbon
    {
        $date = Carbon::canBeCreatedFromFormat($value, 'Y-m-d') ? Carbon::createFromFormat('!Y-m-d', $value) : null;

        return $date?->toDateString() === $value ? $date : null;
    }
}
