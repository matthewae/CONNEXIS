<?php

namespace App\Modules\Workforce;

/**
 * What one worker drew.
 */
final readonly class OvertimeTicket
{
    public function __construct(
        public int $workerId,
        public int $recentCount,
        public int $number,
    ) {}

    /**
     * The random number between 0 and 1, to the power of 1 + the recent overtimes. The highest score wins.
     */
    public function score(): float
    {
        return ($this->number / OvertimeDraw::NUMBERS) ** (1 + $this->recentCount);
    }
}
