<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Approval\ApprovalStatus;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Workforce\Actions\RecordAttendance;
use App\Modules\Workforce\Actions\RequestCorrection;
use App\Modules\Workforce\AttendanceDayInput;
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\AttendanceWindow;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\AttendanceCorrection;
use App\Modules\Workforce\Models\AttendanceSheet;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Queries\CrewAttendance;
use App\Modules\Workforce\WorkDate;
use App\Modules\Workforce\WorkerAccess;
use App\Modules\Workforce\WorkerClass;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The attendance of a whole crew on one day. The rows live in the browser and are sent once, so a
 * supervisor with a weak signal can fill them in without waiting.
 */
class AttendanceDay extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public string $date;

    #[Url(as: 'koreksi')]
    public bool $correcting = false;

    public function mount(): void
    {
        $this->day();
    }

    /**
     * @param  array<mixed>  $rows
     * @return array{errors: array<int, string>}
     */
    public function save(array $rows, RecordAttendance $record): array
    {
        $input = AttendanceDayInput::read($rows);

        if ($input->errors === []) {
            $count = $record->handle(auth()->user(), $this->project, $this->day(), $input->changes);
            $this->toast($count === 0 ? 'Tidak ada yang berubah.' : "Absensi {$count} pekerja disimpan.");
        }

        return ['errors' => $input->errors];
    }

    /**
     * @param  array<mixed>  $rows
     * @return array{errors: array<int, string>, reason?: string}
     */
    public function requestCorrection(array $rows, string $reason, RequestCorrection $request): array
    {
        $input = AttendanceDayInput::read($rows);
        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 300) {
            return ['errors' => $input->errors, 'reason' => 'Tulis alasannya, paling panjang 300 huruf.'];
        }

        if ($input->errors === []) {
            $correction = $request->handle(auth()->user(), $this->project, $this->day(), $input->changes, $reason);
            session()->flash('toast', 'Koreksi diajukan. Absensi berubah setelah disetujui.');
            $this->redirectRoute('workforce.corrections.show', [$this->project, $correction]);
        }

        return ['errors' => $input->errors];
    }

    public function render(CrewAttendance $attendance, AttendanceWindow $window, WorkerAccess $access, Settings $settings): View
    {
        $user = auth()->user();
        $day = $this->day();
        $workers = $attendance->workers($this->project, $day, $day);
        $records = $attendance->records($this->project, $day, $day)->keyBy('worker_id');
        $pending = AttendanceCorrection::query()->where(['project_id' => $this->project->id, 'work_date' => $day, 'status' => ApprovalStatus::Pending])->first();
        $canManage = $this->project->status->isOpen() && $access->holds($user, WorkerAccess::MANAGE, $this->project) && ! $day->isAfter(today());
        $isOpen = $window->isOpen($this->project, $day);

        return view('workforce::attendance.day', [
            'day' => $day,
            'workers' => $workers,
            'records' => $records,
            'sheet' => AttendanceSheet::query()->where(['project_id' => $this->project->id, 'work_date' => $day])->with('recorder')->first(),
            'pending' => $pending,
            'isOpen' => $isOpen,
            'lastDay' => $window->lastDay($this->project, $day),
            'canManage' => $canManage,
            'canCorrect' => $canManage && ! $isOpen && $pending === null,
            'isEditing' => $canManage && $workers->isNotEmpty() && ($isOpen || ($this->correcting && $pending === null)),
            'grid' => [
                'groups' => $this->groups($workers, $records, $attendance->fractionsElsewhere($this->project, $day, array_values($workers->modelKeys())), $settings),
                'draft' => "absensi.{$user->id}.{$this->project->id}.{$this->date}",
            ],
            'statuses' => AttendanceStatus::cases(),
            'overtimes' => $access->holds($user, WorkerAccess::SEE_OVERTIME, $this->project)
                ? OvertimeAssignment::query()->whereBelongsTo($this->project)->where('work_date', $day)->withCount('crew')->orderBy('id')->get()
                : null,
            'canPlanOvertime' => $this->project->status->isOpen() && $access->holds($user, WorkerAccess::MANAGE_OVERTIME, $this->project),
        ])->title('Absensi '.$day->translatedFormat('j F Y'));
    }

    /**
     * Workers with their hours, grouped by class because each class has its own schedule.
     *
     * @param  Collection<int, Worker>  $workers
     * @param  Collection<int, Attendance>  $records
     * @param  array<int, float>  $elsewhere
     * @return list<array{label: string, from: string, until: string, rows: list<array{id: int, name: string, detail: string, elsewhere: float, saved: ?array{status: string, in: ?string, out: ?string, note: ?string}}>}>
     */
    private function groups(Collection $workers, Collection $records, array $elsewhere, Settings $settings): array
    {
        $groups = [];

        foreach (WorkerClass::cases() as $class) {
            // The class of that day, because the worker may have another one now.
            $members = $workers->filter(fn (Worker $worker): bool => ($records->get($worker->id)->worker_class ?? $worker->class) === $class);

            if ($members->isEmpty()) {
                continue;
            }

            $hours = $settings->get($class->hoursSetting(), $this->project, $this->day());
            $groups[] = [
                'label' => $class->label(),
                'from' => $hours['from'],
                'until' => $hours['until'],
                'rows' => array_values($members->map(fn (Worker $worker): array => [
                    'id' => $worker->id,
                    'name' => $worker->name,
                    'detail' => "{$worker->position->name}, {$worker->code}",
                    'elsewhere' => $elsewhere[$worker->id] ?? 0.0,
                    'saved' => $records->get($worker->id)?->entry()->toArray(),
                ])->all()),
            ];
        }

        return $groups;
    }

    private function day(): Carbon
    {
        return WorkDate::parse($this->date) ?? abort(404);
    }
}
