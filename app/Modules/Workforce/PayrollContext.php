<?php

namespace App\Modules\Workforce;

use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Worker;
use Illuminate\Support\Carbon;

/**
 * What the calculation of every payslip in a period shares, read once.
 */
final readonly class PayrollContext
{
    /**
     * @param  array<string, array<int, string>>  $rates  daily rates by date and worker
     * @param  array<string, true>  $daysOff  rest days and holidays by date
     * @param  array<string, int>  $overtimePositions  by worker and date
     */
    public function __construct(
        public PayrollPeriod $period,
        public WageRules $rules,
        private array $rates,
        private array $daysOff,
        private array $overtimePositions,
    ) {}

    public function rateOf(Worker $worker, Carbon $date): ?string
    {
        return $this->rates[$date->toDateString()][$worker->id] ?? null;
    }

    public function isDayOff(Carbon $date): bool
    {
        return isset($this->daysOff[$date->toDateString()]);
    }

    public function positionOf(OvertimeCandidate $candidate): ?int
    {
        return $this->overtimePositions["{$candidate->worker_id}|{$candidate->assignment->work_date->toDateString()}"] ?? null;
    }
}
