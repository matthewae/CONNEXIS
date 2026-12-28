<?php

namespace App\Modules\Workforce\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Modules\Workforce\ClockTime;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimeOption;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Who can work overtime on a project and a day, and why the others cannot.
 */
final class OvertimeOptions
{
    public function __construct(
        private readonly CrewAttendance $attendance,
        private readonly OvertimeLoad $load,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  string  $until  end of the overtime, as "18:00"
     * @param  ?OvertimeAssignment  $except  the assignment that is being changed, whose people do not stand in their own way
     * @return Collection<int, OvertimeOption> by worker, in the order of their names
     */
    public function for(Project $project, Carbon $date, string $until, ?OvertimeAssignment $except = null): Collection
    {
        $workers = $this->attendance->workers($project, $date, $date);
        $ids = array_values($workers->modelKeys());
        $records = $this->attendance->records($project, $date, $date)->keyBy('worker_id');
        $elsewhere = $this->attendance->fractionsElsewhere($project, $date, $ids);
        $recent = $this->load->worked($ids, $date->copy()->subDays($this->lookbackDays($project, $date)), $date->copy()->subDay());
        $week = $this->load->minutesInWeek($ids, $date, $except);
        $taken = $this->load->on($ids, $date, $except);
        $declined = $this->load->declined($ids, $date);

        return $workers->toBase()->mapWithKeys(function (Worker $worker) use ($project, $date, $until, $records, $elsewhere, $recent, $week, $taken, $declined): array {
            $record = $records->get($worker->id);
            $class = $record->worker_class ?? $worker->class;
            $startsAt = $this->settings->get($class->hoursSetting(), $project, $date)['until'];

            return [$worker->id => new OvertimeOption(
                $worker,
                $class,
                $startsAt,
                $recent[$worker->id]['count'] ?? 0,
                $this->presenceProblem($record, $elsewhere[$worker->id] ?? 0.0, $startsAt)
                    ?? $this->takenProblem($taken->get($worker->id), $project)
                    ?? $this->lengthProblem($startsAt, $until, $week[$worker->id] ?? 0, $date),
                $declined[$worker->id] ?? null,
            )];
        });
    }

    public function lookbackDays(Project $project, Carbon $date): int
    {
        return (int) $this->settings->get('workforce.overtime.lookback_days', $project, $date);
    }

    private function presenceProblem(?Attendance $record, float $elsewhere, string $startsAt): ?string
    {
        return $record === null ? 'Absensinya belum diisi' : $record->entry()->overtimeProblem($elsewhere, $startsAt);
    }

    private function takenProblem(?OvertimeCandidate $taken, Project $project): ?string
    {
        return match (true) {
            $taken === null => null,
            $taken->assignment->project_id === $project->id => "Sudah masuk lembur {$taken->assignment->number}",
            default => 'Sudah masuk lembur di proyek lain',
        };
    }

    private function lengthProblem(string $startsAt, string $until, int $minutesInWeek, Carbon $date): ?string
    {
        $minutes = ClockTime::minutesBetween($startsAt, $until);
        $perDay = (int) $this->settings->get('workforce.overtime.daily_limit', on: $date);
        $perWeek = (int) $this->settings->get('workforce.overtime.weekly_limit', on: $date);

        return match (true) {
            $minutes <= 0 => 'Jam kerjanya sampai '.ClockTime::write($startsAt),
            $minutes > $perDay * 60 => "Lebih dari batas {$perDay} jam sehari",
            $minutesInWeek + $minutes > $perWeek * 60 => 'Sudah '.ClockTime::duration($minutesInWeek)." lembur minggu ini, batasnya {$perWeek} jam",
            default => null,
        };
    }
}
