<?php

namespace App\Modules\Workforce\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\OvertimeCandidateStatus;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\PaidLeave;
use App\Modules\Workforce\PayrollStatus;
use App\Modules\Workforce\WorkWeek;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as BaseCollection;

/**
 * Days and overtime that no payslip has paid yet.
 *
 * What was recorded too late for an approved period, such as a corrected day or overtime of the last
 * evening, is paid with the next one. A week that has no payroll at all is never paid along, because
 * its wages may have been paid outside of the application.
 */
final class UnpaidWork
{
    /** How many weeks without payroll are offered. */
    private const WEEKS = 6;

    /**
     * @return Collection<int, Attendance>
     */
    public function attendances(PayrollPeriod $period, PaidLeave $paidLeave): Collection
    {
        return Attendance::query()
            ->where('project_id', $period->project_id)
            ->whereNull('payslip_id')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->whereBetween('work_date', [$period->starts_on, $period->ends_on])
                    ->where(fn (Builder $query) => $query->where('day_fraction', '>', 0)->orWhereIn('status', $paidLeave->statuses())))
                ->orWhere(fn (Builder $query) => $query
                    ->where('work_date', '<', $period->starts_on)
                    ->where('day_fraction', '>', 0)
                    ->whereExists($this->approvedPeriod('attendances.project_id', 'attendances.work_date'))))
            ->orderBy('work_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, OvertimeCandidate>
     */
    public function overtime(PayrollPeriod $period): Collection
    {
        return OvertimeCandidate::query()
            ->whereNull('payslip_id')
            ->where('status', OvertimeCandidateStatus::Accepted)
            ->where('minutes', '>', 0)
            ->whereHas('assignment', fn (Builder $query) => $query
                ->where('project_id', $period->project_id)
                ->where('status', OvertimeStatus::Completed)
                ->where(fn (Builder $query) => $query
                    ->whereBetween('work_date', [$period->starts_on, $period->ends_on])
                    ->orWhere(fn (Builder $query) => $query
                        ->where('work_date', '<', $period->starts_on)
                        ->whereExists($this->approvedPeriod('overtime_assignments.project_id', 'overtime_assignments.work_date')))))
            ->with('assignment')
            ->get()
            ->sortBy(fn (OvertimeCandidate $candidate): string => $candidate->assignment->work_date->toDateString())
            ->values();
    }

    /**
     * Weeks in which people worked but for which nobody prepared the wages, latest first.
     *
     * @return BaseCollection<int, array{from: Carbon, until: Carbon, workers: int}>
     */
    public function weeks(Project $project, int $weekStart): BaseCollection
    {
        $work = Attendance::query()
            ->where('project_id', $project->id)
            ->whereNull('payslip_id')
            ->where('day_fraction', '>', 0)
            ->whereNotExists(fn (QueryBuilder $query) => $query
                ->selectRaw('1')
                ->from('payroll_periods')
                ->whereColumn('payroll_periods.project_id', 'attendances.project_id')
                ->whereNot('payroll_periods.status', PayrollStatus::Cancelled)
                ->whereColumn('payroll_periods.starts_on', '<=', 'attendances.work_date')
                ->whereColumn('payroll_periods.ends_on', '>=', 'attendances.work_date'));

        return $work->clone()->distinct()->orderByDesc('work_date')->pluck('work_date')
            ->map(fn (Carbon $date): Carbon => WorkWeek::firstDay($date, $weekStart))
            ->unique(fn (Carbon $from): string => $from->toDateString())
            ->take(self::WEEKS)
            ->map(fn (Carbon $from): array => [
                'from' => $from,
                'until' => $from->copy()->addDays(6),
                'workers' => $work->clone()->whereBetween('work_date', [$from, $from->copy()->addDays(6)])->distinct()->count('worker_id'),
            ])
            ->values()
            ->toBase();
    }

    /**
     * Weeks that end in a period and in which people worked, but whose wages nobody approved yet. What was
     * recorded too late for an approved week does not count, because it is paid and dated with the next one.
     *
     * @return BaseCollection<int, Carbon> first days, earliest first
     */
    public function unapprovedWeeks(Project $project, ReportFilter $filter, int $weekStart): BaseCollection
    {
        [$from, $until] = [$filter->from->subDays(6), $filter->until];
        $days = Attendance::query()
            ->where('project_id', $project->id)
            ->where('day_fraction', '>', 0)
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $until)
            ->whereNotExists($this->approvedPeriod('attendances.project_id', 'attendances.work_date'))
            ->distinct()
            ->pluck('work_date');
        $evenings = OvertimeAssignment::query()
            ->where('project_id', $project->id)
            ->where('status', OvertimeStatus::Completed)
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $until)
            ->whereHas('candidates', fn (Builder $query) => $query->where('status', OvertimeCandidateStatus::Accepted)->where('minutes', '>', 0))
            ->whereNotExists($this->approvedPeriod('overtime_assignments.project_id', 'overtime_assignments.work_date'))
            ->distinct()
            ->pluck('work_date');

        return $days->concat($evenings)
            ->map(fn (Carbon $date): Carbon => WorkWeek::firstDay($date, $weekStart))
            ->unique(fn (Carbon $first): string => $first->toDateString())
            ->filter(fn (Carbon $first): bool => $first->copy()->addDays(6)->betweenIncluded($filter->from, $filter->until))
            ->sortBy(fn (Carbon $first): string => $first->toDateString())
            ->values()
            ->toBase();
    }

    /**
     * @return callable(QueryBuilder): mixed
     */
    private function approvedPeriod(string $projectColumn, string $dateColumn): callable
    {
        return fn (QueryBuilder $query) => $query
            ->selectRaw('1')
            ->from('payroll_periods')
            ->whereColumn('payroll_periods.project_id', $projectColumn)
            ->where('payroll_periods.status', PayrollStatus::Approved)
            ->whereColumn('payroll_periods.starts_on', '<=', $dateColumn)
            ->whereColumn('payroll_periods.ends_on', '>=', $dateColumn);
    }
}
