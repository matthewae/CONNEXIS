<?php

namespace App\Modules\Workforce;

use App\Core\Projects\Models\Project;
use App\Modules\Workforce\Queries\WageBases;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Adds wages to a recap, with the same rules and the same rounding as payslips. Only the internal
 * version of a report may use this.
 */
final class RecapWages
{
    public function __construct(private readonly WageBases $bases) {}

    public function add(WorkRecap $recap, Project $project): WorkRecap
    {
        return new WorkRecap($recap->weeks->map(function (RecapWeek $week) use ($project): RecapWeek {
            $basis = $this->basis($week, $project);

            return new RecapWeek($week->from, $week->until, $week->lastDay,
                $week->lines->map(fn (RecapLine $line): RecapLine => $line->withWage($this->wage($line->entries, $basis))),
                array_values(array_map(fn ($date): string => $date->toDateString(), array_filter($week->dates(), $basis->isDayOff(...)))));
        }));
    }

    /**
     * Every row on its own, for Excel. The amount keeps its cents, because rounding happens only once
     * for all days with the same rate.
     *
     * @return Collection<int, array{row: stdClass, rate: ?string, amount: ?string}>
     */
    public function entries(WorkRecap $recap, Project $project): Collection
    {
        return $recap->weeks->flatMap(function (RecapWeek $week) use ($project): Collection {
            $basis = $this->basis($week, $project);

            return $week->lines->flatMap(fn (RecapLine $line): Collection => $line->entries)->map(function (stdClass $row) use ($basis): array {
                $set = new PayslipLineSet;
                $rate = $basis->rateOf((int) $row->worker_id, Carbon::parse($row->work_date));

                return ['row' => $row, 'rate' => $rate, 'amount' => $this->addTo($set, $row, $basis) ? (string) $set->value() : null];
            });
        })->values();
    }

    private function basis(RecapWeek $week, Project $project): WageBasis
    {
        $entries = $week->lines->flatMap(fn (RecapLine $line): Collection => $line->entries);

        return $this->bases->of($project, Carbon::instance($week->lastDay),
            array_map(fn ($date): Carbon => Carbon::instance($date), $week->dates()),
            array_values($entries->pluck('worker_id')->unique()->map(fn (mixed $id): int => (int) $id)->all()));
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     */
    private function wage(Collection $rows, WageBasis $basis): RecapWage
    {
        $set = new PayslipLineSet;
        [$rates, $isComplete] = [[], true];

        foreach ($rows as $row) {
            $isComplete = $this->addTo($set, $row, $basis) && $isComplete;
            $rates[] = $basis->rateOf((int) $row->worker_id, Carbon::parse($row->work_date));
        }

        return new RecapWage(
            array_values(array_unique(array_filter($rates))),
            $isComplete ? $set->lines()->reduce(fn (BigDecimal $sum, $line): BigDecimal => $sum->plus($line->amount), BigDecimal::zero()) : null,
        );
    }

    /**
     * @param  stdClass  $row  of InternalAttendance or InternalOvertime
     * @return bool false when the daily rate is missing
     */
    private function addTo(PayslipLineSet $set, stdClass $row, WageBasis $basis): bool
    {
        $date = Carbon::parse($row->work_date);
        $rate = $basis->rateOf((int) $row->worker_id, $date);
        $isDayOff = $basis->isDayOff($date);
        $status = isset($row->status) ? AttendanceStatus::from($row->status) : null;

        if ($status !== null && ! $basis->rules->paysFor($status, $isDayOff)) {
            return true;
        }

        if ($rate === null) {
            return false;
        }

        if ($status === null) {
            $set->addOvertime($basis->rules, (int) $row->minutes, $rate, $isDayOff, (int) $row->position_id);
        } else {
            $set->addDay($basis->rules, $status, (string) $row->day_fraction, $rate, $isDayOff, (int) $row->position_id);
        }

        return true;
    }
}
