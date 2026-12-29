<?php

namespace App\Modules\Workforce;

use Carbon\CarbonInterface;

/**
 * What is needed to say how much work on some dates is worth, read once.
 */
final readonly class WageBasis
{
    /**
     * @param  array<string, array<int, string>>  $rates  daily rates by date and worker
     * @param  array<string, true>  $daysOff  rest days and holidays by date
     */
    public function __construct(
        public WageRules $rules,
        private array $rates,
        private array $daysOff,
    ) {}

    public function rateOf(int $workerId, CarbonInterface $date): ?string
    {
        return $this->rates[$date->toDateString()][$workerId] ?? null;
    }

    public function isDayOff(CarbonInterface $date): bool
    {
        return isset($this->daysOff[$date->toDateString()]);
    }
}
