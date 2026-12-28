<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Approval\Actions\SubmitForApproval;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimeCandidateStatus;
use App\Modules\Workforce\OvertimeHistory;
use App\Modules\Workforce\OvertimeOption;
use App\Modules\Workforce\OvertimePlan;
use App\Modules\Workforce\OvertimeRules;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\Queries\OvertimeOptions;
use App\Modules\Workforce\WorkerAccess;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Everything that happens to a plan before the overtime starts. Each change locks the assignment first.
 */
final class ChangeOvertime
{
    public function __construct(
        private readonly WorkerAccess $access,
        private readonly OvertimeRules $rules,
        private readonly OvertimeOptions $options,
        private readonly SubmitForApproval $submit,
        private readonly OvertimeHistory $history,
    ) {}

    /**
     * Records that people agreed to stay.
     *
     * @param  ?int  $candidateId  null for everyone who was not asked yet
     */
    public function accept(User $actor, OvertimeAssignment $assignment, ?int $candidateId = null): void
    {
        $this->change($actor, $assignment, function (OvertimeAssignment $assignment) use ($candidateId): void {
            $asked = $assignment->crew()
                ->where('status', OvertimeCandidateStatus::Selected)
                ->when($candidateId, fn ($query) => $query->whereKey($candidateId))
                ->with('worker')
                ->get();

            if ($asked->isEmpty()) {
                return;
            }

            $asked->each(fn (OvertimeCandidate $candidate) => $candidate->update(['status' => OvertimeCandidateStatus::Accepted, 'responded_at' => now()]));
            $this->history->record($assignment, 'accepted', after: ['workers' => OvertimeHistory::names($asked)]);
        });
    }

    /**
     * Someone does not join. In a draw the next reserve takes the place, so nobody can be passed over.
     *
     * @param  ?int  $replacementId  worker who takes the place when people were picked by hand
     * @return ?OvertimeCandidate the replacement, when there is one
     */
    public function decline(User $actor, OvertimeAssignment $assignment, int $candidateId, string $reason, ?int $replacementId = null): ?OvertimeCandidate
    {
        return $this->change($actor, $assignment, function (OvertimeAssignment $assignment) use ($candidateId, $reason, $replacementId): ?OvertimeCandidate {
            $declined = $assignment->crew()->with('worker')->find($candidateId)
                ?? throw new BusinessRuleViolation('Orang ini sudah tidak ada di daftar lembur. Muat ulang halaman.');
            $replacement = match (true) {
                $assignment->isDrawn() => $this->nextReserve($assignment),
                $replacementId !== null => $this->join($assignment, $replacementId),
                default => null,
            };

            $declined->update([
                'status' => OvertimeCandidateStatus::Declined,
                'note' => $reason,
                'responded_at' => now(),
                'replaced_by_id' => $replacement?->id,
            ]);
            $this->history->record($assignment, 'declined',
                ['workers' => OvertimeHistory::names([$declined])],
                ['workers' => OvertimeHistory::names(array_filter([$replacement]))],
                $reason);

            return $replacement;
        });
    }

    public function add(User $actor, OvertimeAssignment $assignment, int $workerId): OvertimeCandidate
    {
        return $this->change($actor, $assignment, function (OvertimeAssignment $assignment) use ($workerId): OvertimeCandidate {
            if ($assignment->isDrawn()) {
                throw new BusinessRuleViolation('Orang di undian ini hanya bisa berubah lewat urutan undiannya. Untuk menambah orang, buat lembur baru.');
            }

            $added = $this->join($assignment, $workerId);
            $this->history->record($assignment, 'worker_added', after: ['workers' => OvertimeHistory::names([$added])]);

            return $added;
        });
    }

    public function reschedule(User $actor, OvertimeAssignment $assignment, OvertimePlan $plan): void
    {
        $this->change($actor, $assignment, function (OvertimeAssignment $assignment) use ($plan): void {
            $crew = $assignment->crew()->get();
            $workerIds = array_values($crew->map(fn (OvertimeCandidate $candidate): int => $candidate->worker_id)->all());
            $this->lockWorkers($workerIds);
            $this->rules->ensureEndsInTime($assignment->project, $assignment->work_date, $plan->until);
            $this->rules->ensureCanJoin($assignment->project, $assignment->work_date, $plan->until, $workerIds, $assignment);

            $before = ['overtime_work' => $assignment->purpose, 'planned_end' => $assignment->planned_end];
            $after = ['overtime_work' => $plan->purpose, 'planned_end' => $plan->until];

            if ($before === $after) {
                return;
            }

            // Whoever agreed to stay until 17.30 has not agreed to stay until 18.00.
            if ($plan->until > $assignment->planned_end) {
                $crew->each(fn (OvertimeCandidate $candidate) => $candidate->update(['status' => OvertimeCandidateStatus::Selected, 'responded_at' => null]));
            }

            $assignment->update(['purpose' => $plan->purpose, 'planned_end' => $plan->until]);
            $this->history->record($assignment, 'updated', array_diff_assoc($before, $after), array_diff_assoc($after, $before));
        });
    }

    public function submit(User $actor, OvertimeAssignment $assignment): void
    {
        $this->change($actor, $assignment, function (OvertimeAssignment $assignment) use ($actor): void {
            $crew = $assignment->crew()->get();

            if ($crew->isEmpty()) {
                throw new BusinessRuleViolation('Belum ada orang yang ikut lembur.');
            }

            if ($crew->contains('status', OvertimeCandidateStatus::Selected)) {
                throw new BusinessRuleViolation('Catat dulu kesediaan semua orang, baru ajukan lemburnya.');
            }

            $this->submit->handle($actor, $assignment);
            $assignment->update(['status' => OvertimeStatus::Pending]);
        });
    }

    public function cancel(User $actor, OvertimeAssignment $assignment, string $reason): void
    {
        DB::transaction(function () use ($actor, $assignment, $reason): void {
            $assignment = $this->lock($actor, $assignment);

            if (! $assignment->status->isEditable() && $assignment->status !== OvertimeStatus::Approved) {
                throw new BusinessRuleViolation(match ($assignment->status) {
                    OvertimeStatus::Pending => 'Tarik pengajuannya dulu sebelum membatalkan lembur.',
                    OvertimeStatus::Completed => 'Jam lembur ini sudah diisi. Ubah jamnya menjadi tidak jadi lembur bila memang tidak ada yang lembur.',
                    default => 'Lembur ini sudah dibatalkan.',
                });
            }

            $assignment->update(['status' => OvertimeStatus::Cancelled]);
            $this->history->record($assignment, 'voided', note: $reason);
        });
    }

    /**
     * @template TResult
     *
     * @param  Closure(OvertimeAssignment): TResult  $change
     * @return TResult
     */
    private function change(User $actor, OvertimeAssignment $assignment, Closure $change): mixed
    {
        return DB::transaction(function () use ($actor, $assignment, $change): mixed {
            $assignment = $this->lock($actor, $assignment);

            if (! $assignment->status->isEditable()) {
                throw new BusinessRuleViolation($assignment->status === OvertimeStatus::Pending
                    ? 'Lembur ini sedang menunggu persetujuan. Tarik pengajuannya dulu bila perlu diubah.'
                    : 'Lembur ini sudah diputuskan, jadi daftarnya tidak bisa diubah lagi.');
            }

            return $change($assignment);
        }, attempts: 3);
    }

    private function lock(User $actor, OvertimeAssignment $assignment): OvertimeAssignment
    {
        $locked = OvertimeAssignment::query()->with('project')->lockForUpdate()->findOrFail($assignment->id);
        $this->access->ensureIn($actor, WorkerAccess::MANAGE_OVERTIME, $locked->project);
        $this->rules->ensureOpen($locked->project);

        return $locked;
    }

    /**
     * @param  list<int>  $workerIds
     */
    private function lockWorkers(array $workerIds): void
    {
        Worker::query()->whereKey($workerIds)->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /**
     * The first reserve in the order of the draw who can still stay.
     */
    private function nextReserve(OvertimeAssignment $assignment): ?OvertimeCandidate
    {
        $reserves = $assignment->candidates()->where('status', OvertimeCandidateStatus::Reserve)->orderBy('draw_rank')->get();
        $this->lockWorkers(array_values($reserves->map(fn (OvertimeCandidate $candidate): int => $candidate->worker_id)->all()));
        $options = $this->options->for($assignment->project, $assignment->work_date, $assignment->planned_end, $assignment);
        $next = $reserves->first(fn (OvertimeCandidate $candidate): bool => $options->get($candidate->worker_id)?->isDrawable() === true);
        $next?->update(['status' => OvertimeCandidateStatus::Selected]);

        return $next;
    }

    /**
     * Puts someone on a list that was picked by hand, also when this person did not want to join before.
     */
    private function join(OvertimeAssignment $assignment, int $workerId): OvertimeCandidate
    {
        if ($assignment->crew()->where('worker_id', $workerId)->exists()) {
            throw new BusinessRuleViolation('Pekerja ini sudah ada di daftar lembur.');
        }

        $this->lockWorkers([$workerId]);
        /** @var OvertimeOption $option */
        $option = $this->rules->ensureCanJoin($assignment->project, $assignment->work_date, $assignment->planned_end, [$workerId], $assignment)[$workerId];
        $candidate = $assignment->candidates()->firstOrNew(['worker_id' => $workerId]);
        $candidate->fill([
            'worker_class' => $option->class,
            'starts_at' => $option->startsAt,
            'recent_count' => $option->recentCount,
            'status' => OvertimeCandidateStatus::Selected,
            'note' => null,
            'replaced_by_id' => null,
            'responded_at' => null,
        ])->save();

        return $candidate;
    }
}
