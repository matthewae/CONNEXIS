<?php

namespace App\Modules\Workforce;

/**
 * Which absences are paid as a whole day, as chosen in the settings.
 */
enum PaidLeave: string
{
    case None = 'none';
    case Sick = 'sick';
    case SickAndLeave = 'sick_and_leave';

    /**
     * @return list<AttendanceStatus>
     */
    public function statuses(): array
    {
        return match ($this) {
            self::None => [],
            self::Sick => [AttendanceStatus::Sick],
            self::SickAndLeave => [AttendanceStatus::Sick, AttendanceStatus::Leave],
        };
    }
}
