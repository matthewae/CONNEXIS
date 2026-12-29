<?php

namespace App\Modules\Workforce\Queries;

use App\Core\Settings\Settings;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\OvertimeCandidateStatus;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\WorkWeek;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * How much overtime workers have, on every project together. Do not name other projects, because the
 * user may not know them.
 */
final class OvertimeLoad
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * Overtime that people worked or agreed to work. A plan that nobody submitted does not count.
     *
     * @param  list<int>  $workerIds
     * @return array<int, array{count: int, minutes: int}> by worker, without workers that have none
     */
    public function worked(array $workerIds, Carbon $from, Carbon $until): array
    {
        return $this->engaged($workerIds, $from, $until)
            ->filter(fn (OvertimeCandidate $candidate): bool => $candidate->status === OvertimeCandidateStatus::Accepted
                && in_array($candidate->assignment->status, [OvertimeStatus::Pending, OvertimeStatus::Approved, OvertimeStatus::Completed], true))
            ->groupBy('worker_id')
            ->map(fn (Collection $own): array => ['count' => $own->count(), 'minutes' => (int) $own->sum(fn (OvertimeCandidate $candidate): int => $candidate->expectedMinutes())])
            ->all();
    }

    /**
     * Minutes in the week of a date that are worked or taken by a plan.
     *
     * @param  list<int>  $workerIds
     * @param  ?OvertimeAssignment  $except  the assignment that is being planned
     * @return array<int, int> by worker
     */
    public function minutesInWeek(array $workerIds, Carbon $date, ?OvertimeAssignment $except = null): array
    {
        $from = WorkWeek::firstDay($date, (int) $this->settings->get('workforce.payroll.week_start', on: $date));

        return $this->engaged($workerIds, $from, $from->copy()->addDays(6), $except)
            ->groupBy('worker_id')
            ->map(fn (Collection $own): int => (int) $own->sum(fn (OvertimeCandidate $candidate): int => $candidate->expectedMinutes()))
            ->all();
    }

    /**
     * The overtime that workers already have on a date. Nobody has two on the same day.
     *
     * @param  list<int>  $workerIds
     * @return Collection<int, OvertimeCandidate> by worker
     */
    public function on(array $workerIds, Carbon $date, ?OvertimeAssignment $except = null): Collection
    {
        return $this->engaged($workerIds, $date, $date, $except)->keyBy('worker_id');
    }

    /**
     * Why workers did not want to join on a date, when they were asked before.
     *
     * @param  list<int>  $workerIds
     * @return array<int, string> by worker
     */
    public function declined(array $workerIds, Carbon $date): array
    {
        return OvertimeCandidate::query()
            ->whereIn('worker_id', $workerIds)
            ->where('status', OvertimeCandidateStatus::Declined)
            ->whereHas('assignment', fn (Builder $query) => $query->where('work_date', $date))
            ->pluck('note', 'worker_id')
            ->map(fn (?string $note): string => (string) $note)
            ->all();
    }

    /**
     * @param  list<int>  $workerIds
     * @return Collection<int, OvertimeCandidate>
     */
    private function engaged(array $workerIds, Carbon $from, Carbon $until, ?OvertimeAssignment $except = null): Collection
    {
        return OvertimeCandidate::query()
            ->whereIn('worker_id', $workerIds)
            ->engaged($from, $until)
            ->when($except, fn (Builder $query, OvertimeAssignment $except) => $query->whereNot('overtime_assignment_id', $except->id))
            ->with('assignment')
            ->get();
    }
}
