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

    /**
     * The first date with this weekday, which may be the date itself.
     *
     * @param  int  $weekday  1 for Monday until 7 for Sunday
     */
    public static function next(Carbon $date, int $weekday): Carbon
    {
        return $date->copy()->startOfDay()->addDays(($weekday - $date->dayOfWeekIso + 7) % 7);
    }
}
