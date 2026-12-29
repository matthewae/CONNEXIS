<?php

namespace App\Modules\Workforce;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One wage week of a recap, or the part of it that lies in the period of the report.
 */
final readonly class RecapWeek
{
    /**
     * @param  CarbonImmutable  $lastDay  of the whole week, also when the report stops earlier
     * @param  Collection<int, RecapLine>  $lines
     * @param  list<string>  $daysOff  rest days and holidays, only in the internal version
     */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $until,
        public CarbonImmutable $lastDay,
        public Collection $lines,
        public array $daysOff = [],
    ) {}

    /**
     * @return list<CarbonImmutable>
     */
    public function dates(): array
    {
        return array_map(fn (int $day): CarbonImmutable => $this->from->addDays($day), range(0, (int) $this->from->diffInDays($this->until)));
    }

    /**
     * People at work on one day. Half a day counts as a person too.
     */
    public function peopleOn(CarbonImmutable $date): int
    {
        return $this->lines
            ->flatMap(fn (RecapLine $line): Collection => $line->entries)
            ->filter(fn (object $entry): bool => (float) $entry->day_fraction > 0 && str_starts_with($entry->work_date, $date->toDateString()))
            ->unique('worker_id')
            ->count();
    }

    public function isDayOff(CarbonImmutable $date): bool
    {
        return in_array($date->toDateString(), $this->daysOff, true);
    }
}
