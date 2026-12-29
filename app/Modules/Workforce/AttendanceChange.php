<?php

namespace App\Modules\Workforce;

/**
 * What someone wants to change about one worker on one day, next to what was on their screen.
 */
final readonly class AttendanceChange
{
    /**
     * @param  ?AttendanceEntry  $before  null when nothing was recorded yet
     * @param  ?AttendanceEntry  $after  null to take the record away
     */
    public function __construct(
        public int $workerId,
        public ?AttendanceEntry $before,
        public ?AttendanceEntry $after,
    ) {}
}
