<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Audit\AuditTrail;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Workforce\AttendanceChange;
use App\Modules\Workforce\AttendanceEntry;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\AttendanceSheet;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Queries\CrewAttendance;
use App\Modules\Workforce\Queries\OvertimeLoad;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * The only class that writes attendance. RecordAttendance and ApplyCorrection decide when that is allowed.
 *
 * Call it inside a transaction. It locks the workers, because they may be recorded on two projects at
 * the same moment.
 */
final class AttendanceWriter
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly CrewAttendance $attendance,
        private readonly OvertimeLoad $overtime,
    ) {}

    /**
     * Checks every rule about the content, and leaves out what is recorded like this already.
     *
     * @param  list<AttendanceChange>  $changes
     * @return array<int, array{Worker, AttendanceChange, ?Attendance}> by worker, with the current record
     */
    public function check(Project $project, Carbon $date, array $changes): array
    {
        $workers = Worker::query()
            ->whereKey(array_map(fn (AttendanceChange $change): int => $change->workerId, $changes))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $recorded = $this->recorded($project, $date, $workers);
        $elsewhere = $this->attendance->fractionsElsewhere($project, $date, array_values($workers->modelKeys()));
        $crew = ProjectWorker::query()->whereBelongsTo($project)->whereIn('worker_id', $workers->modelKeys())->during($date)->pluck('worker_id');
        $overtime = $this->overtime->on(array_values($workers->modelKeys()), $date);
        $accepted = [];

        foreach ($changes as $change) {
            $worker = $workers->get($change->workerId) ?? throw new BusinessRuleViolation('Salah satu pekerja sudah tidak terdaftar. Muat ulang halaman.');
            $attendance = $recorded->get($worker->id);
            $current = $attendance?->entry();

            if ($current === null ? $change->after === null : $current->equals($change->after)) {
                continue;
            }

            if ($current === null ? $change->before !== null : ! $current->equals($change->before)) {
                throw new BusinessRuleViolation("Absensi {$worker->name} baru saja diubah orang lain. Muat ulang halaman untuk melihat isinya.");
            }

            if ($attendance?->payslip_id !== null) {
                throw new BusinessRuleViolation("Hari itu sudah masuk slip upah {$worker->name}. Bila keliru, catat selisihnya sebagai penyesuaian di periode upah berikutnya.");
            }

            if ($current === null && ! $crew->contains($worker->id)) {
                throw new BusinessRuleViolation("{$worker->name} tidak terdaftar di proyek ini pada {$date->translatedFormat('j F Y')}.");
            }

            $this->ensureWholeDayAtMost($worker, $change->after, $elsewhere[$worker->id] ?? 0.0);
            $this->ensureOvertimeStays($worker, $change->after, $elsewhere[$worker->id] ?? 0.0, $overtime->get($worker->id), $project);
            $accepted[$worker->id] = [$worker, $change, $attendance];
        }

        return $accepted;
    }

    /**
     * @param  list<AttendanceChange>  $changes
     * @return int how many workers were changed
     */
    public function write(User $recorder, Project $project, Carbon $date, array $changes, string $action, ?string $note = null): int
    {
        $accepted = $this->check($project, $date, $changes);

        if ($accepted === []) {
            return 0;
        }

        $sheet = $this->sheet($recorder, $project, $date);
        $before = $after = [];

        foreach ($accepted as [$worker, $change, $attendance]) {
            $this->store($sheet, $worker, $attendance, $change->after);
            $before[$change->before?->describe() ?? 'Belum diisi'][] = "{$worker->name} ({$worker->code})";
            $after[$change->after?->describe() ?? 'Dikosongkan'][] = "{$worker->name} ({$worker->code})";
        }

        $this->audit->record($action, 'attendance_sheet', $sheet->id, $sheet->label(),
            array_keys($before) === ['Belum diisi'] ? [] : ['attendance' => $this->lines($before)],
            ['attendance' => $this->lines($after)],
            $project->id,
            $note,
            WorkerAccess::VIEW,
        );

        return count($accepted);
    }

    /**
     * Most of a crew has the same day, so the history names them together.
     *
     * @param  array<string, list<string>>  $workers  by what is recorded about them
     * @return list<string>
     */
    private function lines(array $workers): array
    {
        return array_map(fn (string $entry, array $names): string => "{$entry}: ".implode(', ', $names), array_keys($workers), $workers);
    }

    /**
     * @param  Collection<int, Worker>  $workers
     * @return Collection<int, Attendance>
     */
    private function recorded(Project $project, Carbon $date, Collection $workers): Collection
    {
        return Attendance::query()
            ->where('project_id', $project->id)
            ->where('work_date', $date)
            ->whereIn('worker_id', $workers->keys())
            ->get()
            ->keyBy('worker_id');
    }

    private function ensureWholeDayAtMost(Worker $worker, ?AttendanceEntry $entry, float $elsewhere): void
    {
        if ((float) $entry?->status->dayFraction() + $elsewhere > 1) {
            throw new BusinessRuleViolation("{$worker->name} sudah tercatat ".IndonesianNumber::format($elsewhere, 2).' hari di proyek lain pada tanggal ini. Jumlahnya tidak bisa lebih dari 1 hari.');
        }
    }

    /**
     * Overtime follows a whole day of work, so the record may not take that day away.
     */
    private function ensureOvertimeStays(Worker $worker, ?AttendanceEntry $entry, float $elsewhere, ?OvertimeCandidate $overtime, Project $project): void
    {
        if ($overtime === null || $overtime->assignment->project_id !== $project->id) {
            return;
        }

        if ($entry === null || $entry->overtimeProblem($elsewhere, $overtime->starts_at) !== null) {
            throw new BusinessRuleViolation("{$worker->name} ikut lembur {$overtime->assignment->number} pada tanggal ini. Catat dulu di halaman lembur itu bahwa ia tidak ikut, baru ubah absensinya.");
        }
    }

    private function sheet(User $recorder, Project $project, Carbon $date): AttendanceSheet
    {
        $key = ['project_id' => $project->id, 'work_date' => $date];

        // Inserting over an existing row takes a weaker lock first, and then two people block each other.
        if (AttendanceSheet::query()->where($key)->doesntExist()) {
            AttendanceSheet::query()->upsert([[...$key, 'recorded_by' => $recorder->id]], array_keys($key), ['recorded_by']);
        }

        $sheet = AttendanceSheet::query()->where($key)->lockForUpdate()->firstOrFail();
        $sheet->recorded_by = $recorder->id;
        $sheet->updated_at = now();
        $sheet->save();

        return $sheet;
    }

    private function store(AttendanceSheet $sheet, Worker $worker, ?Attendance $attendance, ?AttendanceEntry $entry): void
    {
        if ($entry === null) {
            $attendance?->delete();

            return;
        }

        $attendance ??= new Attendance([
            'attendance_sheet_id' => $sheet->id,
            'project_id' => $sheet->project_id,
            'worker_id' => $worker->id,
            'work_date' => $sheet->work_date,
            'worker_class' => $worker->class,
            'position_id' => $worker->position_id,
        ]);

        $attendance->fill([
            'status' => $entry->status,
            'day_fraction' => $entry->status->dayFraction(),
            'checked_in_at' => $entry->checkedInAt,
            'checked_out_at' => $entry->checkedOutAt,
            'note' => $entry->note,
        ])->save();
    }
}
