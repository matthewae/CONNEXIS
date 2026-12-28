<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\ClockTime;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimeCandidateStatus;
use App\Modules\Workforce\OvertimeHistory;
use App\Modules\Workforce\OvertimeRules;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\Queries\CrewAttendance;
use App\Modules\Workforce\Queries\OvertimeLoad;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Records until when people really stayed. Only these hours are paid, and never more than was approved.
 */
final class RecordOvertimeHours
{
    public function __construct(
        private readonly WorkerAccess $access,
        private readonly OvertimeRules $rules,
        private readonly OvertimeLoad $load,
        private readonly CrewAttendance $attendance,
        private readonly OvertimeHistory $history,
    ) {}

    /**
     * @param  array<int, ?string>  $ends  end by candidate, as "18:00", or null when this person did not stay
     */
    public function handle(User $actor, OvertimeAssignment $assignment, array $ends): void
    {
        DB::transaction(function () use ($actor, $assignment, $ends): void {
            $assignment = OvertimeAssignment::query()->with('project')->lockForUpdate()->findOrFail($assignment->id);
            $this->access->ensureIn($actor, WorkerAccess::MANAGE_OVERTIME, $assignment->project);
            $this->rules->ensureOpen($assignment->project);

            if (! $assignment->status->takesHours()) {
                throw new BusinessRuleViolation('Jam lembur baru bisa diisi setelah lemburnya disetujui.');
            }

            // Payslips take overtime while they hold the workers.
            Worker::query()->whereKey($assignment->crew()->pluck('worker_id'))->orderBy('id')->lockForUpdate()->pluck('id');
            $crew = $assignment->crew()->where('status', OvertimeCandidateStatus::Accepted)->with('worker')->get();

            if ($crew->contains(fn (OvertimeCandidate $candidate): bool => ! array_key_exists($candidate->id, $ends))) {
                throw new BusinessRuleViolation('Daftar orangnya baru saja berubah. Muat ulang halaman.');
            }

            $staying = $crew->filter(fn (OvertimeCandidate $candidate): bool => $ends[$candidate->id] !== null);
            $staying->each(fn (OvertimeCandidate $candidate) => $this->ensurePossible($assignment, $candidate, (string) $ends[$candidate->id]));
            $this->ensurePresent($assignment, $staying);

            $before = $after = [];

            foreach ($crew as $candidate) {
                $end = $ends[$candidate->id];
                $old = $candidate->describeHours();

                if ($candidate->payslip_id !== null && $end !== $candidate->ended_at) {
                    throw new BusinessRuleViolation("Lembur ini sudah masuk slip upah {$candidate->worker->name}. Bila keliru, catat selisihnya sebagai penyesuaian di periode upah berikutnya.");
                }

                $candidate->update(['ended_at' => $end, 'minutes' => $end === null ? 0 : ClockTime::minutesBetween($candidate->starts_at, $end)]);

                if ($candidate->describeHours() !== $old) {
                    $before[] = "{$candidate->worker->name}: {$old}";
                    $after[] = "{$candidate->worker->name}: {$candidate->describeHours()}";
                }
            }

            if ($after !== []) {
                $isFirst = $assignment->status === OvertimeStatus::Approved;
                $assignment->update(['status' => OvertimeStatus::Completed]);
                $this->history->record($assignment, 'hours_recorded', $isFirst ? [] : ['overtime_hours' => $before], ['overtime_hours' => $after]);
            }
        }, attempts: 3);
    }

    private function ensurePossible(OvertimeAssignment $assignment, OvertimeCandidate $candidate, string $end): void
    {
        $name = $candidate->worker->name;

        if ($end <= $candidate->starts_at) {
            throw new BusinessRuleViolation("Lembur {$name} dimulai ".ClockTime::write($candidate->starts_at).', jadi jam selesainya harus sesudah itu. Tandai tidak jadi bila tidak lembur.');
        }

        if ($end > $assignment->planned_end) {
            throw new BusinessRuleViolation("Jam selesai {$name} melewati ".ClockTime::write($assignment->planned_end).', batas yang disetujui.');
        }

        if ($assignment->work_date->copy()->setTimeFromTimeString($end)->isAfter(now())) {
            throw new BusinessRuleViolation('Sekarang belum '.ClockTime::write($end).'. Isi jam selesai setelah pekerja pulang.');
        }
    }

    /**
     * Someone who was marked as "did not stay" was free for other changes, so look again.
     *
     * @param  Collection<int, OvertimeCandidate>  $staying
     */
    private function ensurePresent(OvertimeAssignment $assignment, Collection $staying): void
    {
        $workerIds = array_values($staying->map(fn (OvertimeCandidate $candidate): int => $candidate->worker_id)->all());
        $records = Attendance::query()
            ->where('project_id', $assignment->project_id)
            ->where('work_date', $assignment->work_date)
            ->whereIn('worker_id', $workerIds)
            ->get()
            ->keyBy('worker_id');
        $elsewhere = $this->attendance->fractionsElsewhere($assignment->project, $assignment->work_date, $workerIds);
        $taken = $this->load->on($workerIds, $assignment->work_date, $assignment);

        foreach ($staying as $candidate) {
            $record = $records->get($candidate->worker_id);
            $problem = $record === null ? 'Absensinya belum diisi' : $record->entry()->overtimeProblem($elsewhere[$candidate->worker_id] ?? 0.0, $candidate->starts_at);

            if ($problem !== null) {
                throw new BusinessRuleViolation("Jam lembur {$candidate->worker->name} tidak bisa diisi. {$problem}.");
            }

            if ($taken->has($candidate->worker_id)) {
                throw new BusinessRuleViolation("{$candidate->worker->name} sudah masuk lembur lain pada tanggal ini.");
            }
        }
    }
}
