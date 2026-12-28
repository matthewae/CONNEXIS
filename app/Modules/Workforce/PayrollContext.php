<?php

namespace App\Modules\Workforce;

use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\PayrollPeriod;

/**
 * What the calculation of every payslip in a period shares, read once.
 */
final readonly class PayrollContext
{
    /**
     * @param  array<string, int>  $overtimePositions  by worker and date
     */
    public function __construct(
        public PayrollPeriod $period,
        public WageBasis $basis,
        private array $overtimePositions,
    ) {}

    public function positionOf(OvertimeCandidate $candidate): ?int
    {
        return $this->overtimePositions["{$candidate->worker_id}|{$candidate->assignment->work_date->toDateString()}"] ?? null;
    }
}
