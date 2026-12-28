<?php

namespace App\Modules\Workforce;

use App\Modules\Workforce\Models\Worker;

/**
 * Whether someone can work overtime on a day, and what counts for the draw.
 */
final readonly class OvertimeOption
{
    /**
     * @param  int  $recentCount  overtimes in the days before
     * @param  ?string  $problem  why this worker cannot join
     * @param  ?string  $declined  why this worker did not want to join on this day, when asked before
     */
    public function __construct(
        public Worker $worker,
        public WorkerClass $class,
        public string $startsAt,
        public int $recentCount,
        public ?string $problem,
        public ?string $declined,
    ) {}

    /**
     * Someone who already said no takes no part in another draw, but may still be asked again in person.
     */
    public function isDrawable(): bool
    {
        return $this->problem === null && $this->declined === null;
    }

    /**
     * Compared to someone without recent overtime, for example "1/3".
     */
    public function chance(): string
    {
        return $this->recentCount === 0 ? 'penuh' : '1/'.(1 + $this->recentCount);
    }
}
