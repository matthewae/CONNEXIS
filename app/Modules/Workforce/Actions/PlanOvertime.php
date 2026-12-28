<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\OvertimeCandidateStatus;
use App\Modules\Workforce\OvertimeDraw;
use App\Modules\Workforce\OvertimeHistory;
use App\Modules\Workforce\OvertimeMethod;
use App\Modules\Workforce\OvertimeOption;
use App\Modules\Workforce\OvertimePlan;
use App\Modules\Workforce\OvertimeRules;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\Queries\CrewAttendance;
use App\Modules\Workforce\Queries\OvertimeOptions;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Chooses people for overtime, by a draw or by hand. The result is a draft: the people are asked, and
 * then someone else approves it.
 */
final class PlanOvertime
{
    private const NUMBER_CODE = 'SPKL';

    public function __construct(
        private readonly WorkerAccess $access,
        private readonly OvertimeRules $rules,
        private readonly OvertimeOptions $options,
        private readonly CrewAttendance $attendance,
        private readonly DocumentNumberer $numberer,
        private readonly OvertimeHistory $history,
    ) {}

    /**
     * Everyone who can stay takes part in the draw, and those who are not chosen are the reserves.
     */
    public function draw(User $actor, Project $project, Carbon $date, OvertimePlan $plan, int $count): OvertimeAssignment
    {
        $this->ensurePlannable($actor, $project, $date, $plan);

        if (! $date->isToday()) {
            throw new BusinessRuleViolation('Undian hanya untuk lembur hari ini. Untuk tanggal yang sudah lewat, pilih langsung orang yang benar-benar lembur.');
        }

        return DB::transaction(function () use ($actor, $project, $date, $plan, $count): OvertimeAssignment {
            $this->lock(array_values($this->attendance->workers($project, $date, $date)->modelKeys()));
            $options = $this->options->for($project, $date, $plan->until)->filter(fn (OvertimeOption $option): bool => $option->isDrawable());

            if ($options->count() < $count) {
                throw new BusinessRuleViolation($options->isEmpty()
                    ? 'Belum ada pekerja yang memenuhi syarat lembur.'
                    : "Hanya {$options->count()} orang yang memenuhi syarat. Kurangi jumlahnya.");
            }

            $assignment = $this->create($actor, $project, $date, $plan, OvertimeMethod::Random, $count, [
                'draw_seed' => OvertimeDraw::seed(),
                'lookback_days' => $this->options->lookbackDays($project, $date),
            ]);
            $tickets = OvertimeDraw::run((int) $assignment->draw_seed, $options->map(fn (OvertimeOption $option): int => $option->recentCount)->all());

            foreach ($tickets as $index => $ticket) {
                $this->add($assignment, $options[$ticket->workerId], $index < $count ? OvertimeCandidateStatus::Selected : OvertimeCandidateStatus::Reserve, [
                    'draw_number' => $ticket->number,
                    'draw_rank' => $index + 1,
                ]);
            }

            $this->history->record($assignment, 'drawn', after: [
                ...$this->describe($plan),
                'workers' => OvertimeHistory::names($assignment->crew()->get()),
                'pool' => count($tickets).' orang',
                'draw_seed' => (string) $assignment->draw_seed,
            ]);

            return $assignment;
        }, attempts: 3);
    }

    /**
     * @param  list<int>  $workerIds
     */
    public function pick(User $actor, Project $project, Carbon $date, OvertimePlan $plan, array $workerIds): OvertimeAssignment
    {
        $this->ensurePlannable($actor, $project, $date, $plan);

        if ($workerIds === []) {
            throw new BusinessRuleViolation('Pilih paling sedikit satu pekerja.');
        }

        return DB::transaction(function () use ($actor, $project, $date, $plan, $workerIds): OvertimeAssignment {
            $this->lock($workerIds);
            $options = $this->rules->ensureCanJoin($project, $date, $plan->until, $workerIds);
            $assignment = $this->create($actor, $project, $date, $plan, OvertimeMethod::Manual, $options->count());
            $options->each(fn (OvertimeOption $option) => $this->add($assignment, $option, OvertimeCandidateStatus::Selected));

            $this->history->record($assignment, 'picked', after: [...$this->describe($plan), 'workers' => OvertimeHistory::names($assignment->crew()->get())]);

            return $assignment;
        }, attempts: 3);
    }

    private function ensurePlannable(User $actor, Project $project, Carbon $date, OvertimePlan $plan): void
    {
        $this->access->ensureIn($actor, WorkerAccess::MANAGE_OVERTIME, $project);
        $this->rules->ensureOpen($project);

        if ($date->isAfter(today())) {
            throw new BusinessRuleViolation('Lembur dipilih dari pekerja yang hadir, jadi baru bisa diatur pada harinya.');
        }

        $this->rules->ensureEndsInTime($project, $date, $plan->until);
    }

    /**
     * Attendance and overtime on another project may change at the same moment, and they take the same locks.
     *
     * @param  list<int>  $workerIds
     */
    private function lock(array $workerIds): void
    {
        Worker::query()->whereKey($workerIds)->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /**
     * @param  array<string, mixed>  $draw
     */
    private function create(User $actor, Project $project, Carbon $date, OvertimePlan $plan, OvertimeMethod $method, int $count, array $draw = []): OvertimeAssignment
    {
        return OvertimeAssignment::query()->create([
            'number' => $this->numberer->next(self::NUMBER_CODE, $project, $date),
            'project_id' => $project->id,
            'work_date' => $date,
            'purpose' => $plan->purpose,
            'planned_end' => $plan->until,
            'method' => $method,
            'requested_count' => $count,
            'status' => OvertimeStatus::Draft,
            'created_by' => $actor->id,
            ...$draw,
        ]);
    }

    /**
     * @param  array<string, int>  $draw
     */
    private function add(OvertimeAssignment $assignment, OvertimeOption $option, OvertimeCandidateStatus $status, array $draw = []): void
    {
        $assignment->candidates()->create([
            'worker_id' => $option->worker->id,
            'worker_class' => $option->class,
            'starts_at' => $option->startsAt,
            'recent_count' => $option->recentCount,
            'status' => $status,
            ...$draw,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function describe(OvertimePlan $plan): array
    {
        return ['overtime_work' => $plan->purpose, 'planned_end' => $plan->until];
    }
}
