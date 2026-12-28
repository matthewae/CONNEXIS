<?php

namespace App\Modules\Workforce;

use App\Core\Reporting\ReportFilter;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Attendance or overtime as a report prints it: by wage week, and then by worker and position. Both
 * versions of a report are arranged here, so their days and hours cannot differ.
 */
final readonly class WorkRecap
{
    /**
     * @param  Collection<int, RecapWeek>  $weeks
     */
    public function __construct(public Collection $weeks) {}

    /**
     * @param  Collection<int, stdClass>  $rows  with worker_id, worker_name, position_id, position_name, and work_date
     * @param  int  $weekStart  1 for Monday until 7 for Sunday
     */
    public static function of(Collection $rows, ReportFilter $filter, int $weekStart): self
    {
        $weeks = $rows
            ->groupBy(fn (object $row): string => WorkWeek::firstDay(Carbon::parse($row->work_date), $weekStart)->toDateString())
            ->sortKeys()
            ->map(function (Collection $rows, string $firstDay) use ($filter): RecapWeek {
                $first = CarbonImmutable::parse($firstDay);

                return new RecapWeek($first->max($filter->from), $first->addDays(6)->min($filter->until), $first->addDays(6), $rows
                    ->groupBy(fn (object $row): string => implode('|', [$row->worker_id, $row->position_id, $row->worker_class ?? '']))
                    ->map(self::line(...))
                    ->values());
            });

        return new self($weeks->values());
    }

    /**
     * Everybody over all weeks.
     *
     * @return Collection<int, RecapLine>
     */
    public function workers(): Collection
    {
        return $this->merged(fn (RecapLine $line): string => implode('|', [mb_strtolower($line->workerName), $line->workerId, $line->positionName, $line->class?->value]));
    }

    /**
     * Every position over all weeks.
     *
     * @return Collection<int, RecapLine>
     */
    public function positions(): Collection
    {
        return $this->merged(fn (RecapLine $line): string => implode('|', [$line->class?->value, mb_strtolower($line->positionName)]));
    }

    public function total(): RecapLine
    {
        return RecapLine::merge($this->lines());
    }

    /**
     * @return Collection<int, RecapLine>
     */
    public function lines(): Collection
    {
        return $this->weeks->flatMap(fn (RecapWeek $week): Collection => $week->lines)->values();
    }

    /**
     * Lines on paper: those of every week, and those of the total when there is more than one week.
     */
    public function countLines(): int
    {
        return $this->lines()->count() + ($this->weeks->count() > 1 ? $this->workers()->count() : 0);
    }

    /**
     * @param  Closure(RecapLine): string  $key  also the order of the result
     * @return Collection<int, RecapLine>
     */
    private function merged(Closure $key): Collection
    {
        return $this->lines()->groupBy($key)->sortKeys()->map(RecapLine::merge(...))->values();
    }

    /**
     * @param  Collection<int, stdClass>  $entries
     */
    private static function line(Collection $entries): RecapLine
    {
        $first = $entries->firstOrFail();

        return new RecapLine((int) $first->worker_id, $first->worker_name, $first->position_name,
            isset($first->worker_class) ? WorkerClass::from($first->worker_class) : null, $entries->values());
    }
}
