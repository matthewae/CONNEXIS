<?php

namespace App\Modules\Workforce;

/**
 * What a line of a payslip is, in the order in which a payslip lists them.
 */
enum PayslipLineKind: string
{
    case Attendance = 'attendance';
    case Holiday = 'holiday';
    case Leave = 'leave';
    case Overtime = 'overtime';
    case Addition = 'addition';
    case Overpayment = 'overpayment';
    case Deduction = 'deduction';

    public function isEarning(): bool
    {
        return ! in_array($this, [self::Overpayment, self::Deduction], true);
    }

    /**
     * Whether the quantity counts hours. The others count days, or nothing at all.
     */
    public function countsHours(): bool
    {
        return $this === self::Holiday || $this === self::Overtime;
    }

    public function countsDays(): bool
    {
        return $this === self::Attendance || $this === self::Leave;
    }

    public function position(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
