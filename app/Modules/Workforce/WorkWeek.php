<?php

namespace App\Modules\Workforce;

use Illuminate\Support\Carbon;

final class WorkWeek
{
    /**
     * @param  int  $weekStart  1 for Monday until 7 for Sunday
     */
    public static function firstDay(Carbon $date, int $weekStart): Carbon
    {
        return $date->copy()->subDays(($date->dayOfWeekIso - $weekStart + 7) % 7);
    }
}
