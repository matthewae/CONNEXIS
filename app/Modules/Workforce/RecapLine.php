<?php

namespace App\Modules\Workforce;

use Illuminate\Support\Collection;
use stdClass;

/**
 * The work of one person in one position, as one line of a recap.
 */
final readonly class RecapLine
{
    /**
     * @param  Collection<int, stdClass>  $entries  rows of the query, in the order of their dates
     * @param  ?RecapWage  $wage  only in the internal version
     */
    public function __construct(
        public int $workerId,
        public string $workerName,
        public string $positionName,
        public ?WorkerClass $class,
        public Collection $entries,
        public ?RecapWage $wage = null,
    ) {}

    /**
     * Several lines as one, for a total. Name and position are those of the first.
     *
     * @param  Collection<array-key, self>  $lines
     */
    public static function merge(Collection $lines): self
    {
        $first = $lines->firstOrFail();
        $wages = $lines->pluck('wage')->filter();

        return new self($first->workerId, $first->workerName, $first->positionName, $first->class,
            $lines->flatMap(fn (self $line): Collection => $line->entries)->values(),
            $wages->isEmpty() ? null : RecapWage::sum($wages));
    }

    public function withWage(RecapWage $wage): self
    {
        return new self($this->workerId, $this->workerName, $this->positionName, $this->class, $this->entries, $wage);
    }

    public function days(): float
    {
        return (float) $this->entries->sum(fn (object $entry): float => (float) $entry->day_fraction);
    }

    public function minutes(): int
    {
        return (int) $this->entries->sum('minutes');
    }

    /**
     * How many people, for a line that merges several.
     */
    public function people(): int
    {
        return $this->entries->unique('worker_id')->count();
    }
}
