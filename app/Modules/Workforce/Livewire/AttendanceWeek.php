<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Approval\ApprovalStatus;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportCatalog;
use App\Core\Settings\Settings;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\AttendanceWeekDay;
use App\Modules\Workforce\AttendanceWindow;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\AttendanceCorrection;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Queries\CrewAttendance;
use App\Modules\Workforce\Reports\AttendanceReport;
use App\Modules\Workforce\WorkDate;
use App\Modules\Workforce\WorkerAccess;
use App\Modules\Workforce\WorkWeek;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One wage period of a project: which days are filled in, and how many days everyone worked.
 */
class AttendanceWeek extends Component
{
    private const CORRECTIONS = 10;

    #[Locked]
    public Project $project;

    #[Url(as: 'minggu')]
    public string $week = '';

    public function render(CrewAttendance $attendance, AttendanceWindow $window, WorkerAccess $access, Settings $settings, ReportCatalog $reports): View
    {
        $from = WorkWeek::firstDay(WorkDate::parse($this->week) ?? today(), (int) $settings->get('workforce.payroll.week_start'));
        $until = $from->copy()->addDays(6);
        $records = $attendance->records($this->project, $from, $until);
        $crew = ProjectWorker::query()->whereBelongsTo($this->project)->during($from, $until)->get();
        $corrections = AttendanceCorrection::query()
            ->whereBelongsTo($this->project)
            ->with('requester')
            ->withCount('lines')
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ApprovalStatus::Pending->value])
            ->latest('id')
            ->limit(self::CORRECTIONS)
            ->get();

        return view('workforce::attendance.week', [
            'from' => $from,
            'until' => $until,
            'days' => $this->days($from, $crew, $records, $window),
            'workers' => $attendance->workers($this->project, $from, $until),
            'records' => $records->groupBy('worker_id')->map(fn (Collection $own) => $own->keyBy(fn (Attendance $record): string => $record->work_date->toDateString())),
            'totals' => $records->groupBy('worker_id')->map(fn (Collection $own): float => (float) $own->sum(fn (Attendance $record): float => (float) $record->day_fraction)),
            'corrections' => $corrections,
            'statuses' => AttendanceStatus::cases(),
            'canManage' => $this->project->status->isOpen() && $access->holds(auth()->user(), WorkerAccess::MANAGE, $this->project),
            'canPrint' => isset($reports->for(auth()->user(), $this->project)[AttendanceReport::KEY]),
        ])->title('Absensi');
    }

    /**
     * @param  Collection<int, ProjectWorker>  $crew
     * @param  Collection<int, Attendance>  $records
     * @return list<AttendanceWeekDay>
     */
    private function days(Carbon $from, Collection $crew, Collection $records, AttendanceWindow $window): array
    {
        $days = [];

        foreach (range(0, 6) as $offset) {
            $date = $from->copy()->addDays($offset);
            $own = $records->filter(fn (Attendance $record): bool => $record->work_date->isSameDay($date));
            $members = $crew->filter(fn (ProjectWorker $member): bool => $member->joined_on->lte($date) && ($member->left_on === null || $member->left_on->gte($date)));

            $days[] = new AttendanceWeekDay(
                $date,
                $own->countBy(fn (Attendance $record): string => $record->status->value)->all(),
                $members->whereNotIn('worker_id', $own->pluck('worker_id'))->count(),
                $window->isOpen($this->project, $date),
            );
        }

        return $days;
    }
}
