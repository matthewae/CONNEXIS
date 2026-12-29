<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Workforce\Actions\ChangeOvertime;
use App\Modules\Workforce\Actions\RecordOvertimeHours;
use App\Modules\Workforce\ClockTime;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\OvertimeCandidateStatus;
use App\Modules\Workforce\OvertimeDraw;
use App\Modules\Workforce\OvertimeOption;
use App\Modules\Workforce\OvertimePlan;
use App\Modules\Workforce\OvertimeRules;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\OvertimeTicket;
use App\Modules\Workforce\Queries\OvertimeOptions;
use App\Modules\Workforce\Rules\TimeOfDay;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One overtime assignment: who was chosen and how, who agreed, the approval, and the hours.
 */
class OvertimeShow extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public OvertimeAssignment $overtime;

    #[Locked]
    public ?int $declining = null;

    public string $decline_reason = '';

    public string $replacement_id = '';

    public string $worker_id = '';

    public string $purpose = '';

    public string $until = '';

    public string $cancel_reason = '';

    public bool $editing_hours = false;

    /** @var array<int, string> end by candidate, as people write it */
    public array $ends = [];

    /** @var array<int, bool> candidates who did not stay in the end */
    public array $skipped = [];

    public function mount(): void
    {
        $this->purpose = $this->overtime->purpose;
        $this->until = ClockTime::write($this->overtime->planned_end);

        foreach ($this->overtime->crew()->get() as $candidate) {
            $this->ends[$candidate->id] = $candidate->ended_at === null ? '' : ClockTime::write($candidate->ended_at);
            $this->skipped[$candidate->id] = $candidate->minutes === 0;
        }
    }

    public function accept(?int $candidateId, ChangeOvertime $change): void
    {
        $change->accept(auth()->user(), $this->overtime, $candidateId);
    }

    public function askToDecline(int $candidateId): void
    {
        $this->declining = $candidateId;
        $this->reset('decline_reason', 'replacement_id');
        $this->resetValidation();
        $this->dispatch('open-dialog', name: 'decline');
    }

    public function decline(ChangeOvertime $change): void
    {
        $data = $this->validate([
            'decline_reason' => ['required', 'string', 'max:200'],
            'replacement_id' => ['nullable', 'integer'],
        ], attributes: ['decline_reason' => 'alasan']);

        $replacement = $change->decline(auth()->user(), $this->overtime, (int) $this->declining, trim($data['decline_reason']), (int) $data['replacement_id'] ?: null);

        $this->dispatch('close-dialog', name: 'decline');
        $this->toast($replacement === null ? 'Dikeluarkan dari daftar lembur.' : "Digantikan {$replacement->worker->name}. Tanyakan kesediaannya.");
    }

    public function addWorker(ChangeOvertime $change): void
    {
        $data = $this->validate(['worker_id' => ['required', 'integer']], ['worker_id.required' => 'Pilih pekerjanya dulu.']);

        $added = $change->add(auth()->user(), $this->overtime, (int) $data['worker_id']);

        $this->reset('worker_id');
        $this->dispatch('close-dialog', name: 'add-worker');
        $this->toast("{$added->worker->name} ditambahkan. Tanyakan kesediaannya.");
    }

    public function reschedule(ChangeOvertime $change): void
    {
        $data = $this->validate([
            'purpose' => ['required', 'string', 'max:200'],
            'until' => ['required', new TimeOfDay],
        ], attributes: ['purpose' => 'pekerjaan', 'until' => 'jam selesai']);

        $change->reschedule(auth()->user(), $this->overtime, new OvertimePlan(trim($data['purpose']), (string) ClockTime::parse($data['until'])));

        $this->reload('Perubahan disimpan.');
    }

    public function submitForApproval(ChangeOvertime $change): void
    {
        $change->submit(auth()->user(), $this->overtime);

        $this->reload('Lembur diajukan. Penyetuju sudah diberi tahu.');
    }

    public function saveHours(RecordOvertimeHours $record): void
    {
        $ends = [];
        $this->resetValidation();

        foreach ($this->ends as $candidateId => $text) {
            $end = ($this->skipped[$candidateId] ?? false) ? null : ClockTime::parse((string) $text);
            $ends[(int) $candidateId] = $end;

            if ($end === null && ! ($this->skipped[$candidateId] ?? false)) {
                $this->addError("ends.{$candidateId}", 'Tulis jam seperti 18.00, atau centang tidak jadi.');
            }
        }

        if ($this->getErrorBag()->isEmpty()) {
            $record->handle(auth()->user(), $this->overtime, $ends);

            $this->reload('Jam lembur disimpan.');
        }
    }

    public function cancel(ChangeOvertime $change): void
    {
        $data = $this->validate(['cancel_reason' => ['required', 'string', 'max:300']], attributes: ['cancel_reason' => 'alasan']);

        $change->cancel(auth()->user(), $this->overtime, $data['cancel_reason']);

        $this->reload('Lembur dibatalkan.');
    }

    public function render(WorkerAccess $access, OvertimeOptions $options): View
    {
        $user = auth()->user();
        abort_unless($this->overtime->project_id === $this->project->id, 404);

        $this->overtime->refresh()->setRelation('project', $this->project);
        $status = $this->overtime->status;
        $canManage = $this->project->status->isOpen() && $access->holds($user, WorkerAccess::MANAGE_OVERTIME, $this->project);
        $canChange = $canManage && $status->isEditable();
        $candidates = $this->overtime->candidates()->with('worker.position', 'replacement.worker')->orderBy('draw_rank')->orderBy('id')->get()
            ->each(fn (OvertimeCandidate $candidate) => $candidate->setRelation('assignment', $this->overtime));
        $crew = $candidates->whereIn('status', OvertimeCandidateStatus::joining())->values();

        return view('workforce::overtime.show', [
            'crew' => $crew,
            'unasked' => $crew->where('status', OvertimeCandidateStatus::Selected)->count(),
            'declined' => $candidates->where('status', OvertimeCandidateStatus::Declined),
            'tickets' => $this->overtime->isDrawn() ? $candidates : null,
            'isRepeatable' => $this->overtime->isDrawn() && $this->isRepeatable($candidates),
            'nextReserve' => $canChange && $this->overtime->isDrawn() ? $candidates->firstWhere('status', OvertimeCandidateStatus::Reserve) : null,
            'joinable' => $canChange && ! $this->overtime->isDrawn() ? $this->joinable($options, $crew) : collect(),
            'others' => OvertimeAssignment::query()->whereBelongsTo($this->project)->where('work_date', $this->overtime->work_date)->whereKeyNot($this->overtime->id)->orderBy('id')->get(),
            'canChange' => $canChange,
            'canPrint' => $status->takesHours() && $user->canAny([WorkerAccess::EXPORT_OVERTIME, WorkerAccess::MANAGE_OVERTIME], $this->project),
            'canCancel' => $canManage && ($status->isEditable() || $status === OvertimeStatus::Approved),
            'canRecordHours' => $canManage && $status->takesHours(),
            'isRecordingHours' => $canManage && ($status === OvertimeStatus::Approved || ($status === OvertimeStatus::Completed && $this->editing_hours)),
            'canOpenWorkers' => $access->holds($user, WorkerAccess::VIEW, $this->project),
            'latestEnd' => ClockTime::write(app(OvertimeRules::class)->latestEnd($this->project, $this->overtime->work_date)),
        ])->title("Lembur {$this->overtime->work_date->translatedFormat('j F Y')}");
    }

    /**
     * Whether the stored seed still gives the stored result, so a changed row does not go unnoticed.
     *
     * @param  Collection<int, OvertimeCandidate>  $candidates
     */
    private function isRepeatable(Collection $candidates): bool
    {
        $repeated = OvertimeDraw::run((int) $this->overtime->draw_seed, $candidates->mapWithKeys(fn (OvertimeCandidate $candidate): array => [$candidate->worker_id => $candidate->recent_count])->all());

        return array_map(fn (OvertimeTicket $ticket): array => [$ticket->workerId, $ticket->number], $repeated)
            === array_values($candidates->map(fn (OvertimeCandidate $candidate): array => [$candidate->worker_id, $candidate->draw_number])->all());
    }

    /**
     * @param  Collection<int, OvertimeCandidate>  $crew
     * @return BaseCollection<int, OvertimeOption>
     */
    private function joinable(OvertimeOptions $options, Collection $crew): BaseCollection
    {
        return $options->for($this->project, $this->overtime->work_date, $this->overtime->planned_end, $this->overtime)
            ->filter(fn (OvertimeOption $option): bool => $option->problem === null)
            ->except($crew->pluck('worker_id')->all());
    }

    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('workforce.overtime.show', [$this->project, $this->overtime]);
    }
}
