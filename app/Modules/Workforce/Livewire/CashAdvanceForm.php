<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Workforce\Actions\RequestCashAdvance;
use App\Modules\Workforce\CashAdvanceData;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Queries\CashAdvances;
use App\Modules\Workforce\Queries\WorkerRates;
use App\Modules\Workforce\WageRules;
use App\Modules\Workforce\WorkDate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Asks for a cash advance, or changes a request that came back.
 */
class CashAdvanceForm extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public ?CashAdvance $advance = null;

    #[Url(as: 'pekerja')]
    public string $worker_id = '';

    public string $requested_on = '';

    public string $amount = '';

    public string $purpose = '';

    public function mount(?CashAdvance $advance = null): void
    {
        $this->advance = $advance?->exists ? $advance : null;
        $this->requested_on = today()->toDateString();

        if ($this->advance !== null) {
            abort_unless($this->advance->project_id === $this->project->id && $this->advance->status->isEditable(), 404);
            $this->worker_id = (string) $this->advance->worker_id;
            $this->requested_on = $this->advance->requested_on->toDateString();
            $this->amount = IndonesianNumber::format($this->advance->amount);
            $this->purpose = $this->advance->purpose;
        }
    }

    public function updatedAmount(): void
    {
        $amount = IndonesianNumber::parse($this->amount);
        $this->amount = $amount === null ? $this->amount : IndonesianNumber::format($amount);
    }

    public function save(RequestCashAdvance $request): void
    {
        $data = $this->validate([
            'worker_id' => ['required', 'integer'],
            'requested_on' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', new IndonesianDecimal(max: '1000000000', decimals: 0, exclusiveMin: true)],
            'purpose' => ['required', 'string', 'max:200'],
        ], [
            'worker_id.required' => 'Pilih pekerjanya.',
            'requested_on.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
        ], ['requested_on' => 'tanggal pengajuan', 'amount' => 'jumlah', 'purpose' => 'keperluan']);

        $advance = new CashAdvanceData(
            workerId: (int) $data['worker_id'],
            amount: (string) IndonesianNumber::parse($data['amount']),
            purpose: trim($data['purpose']),
            requestedOn: Carbon::createFromFormat('!Y-m-d', $data['requested_on']),
        );

        if ($this->advance === null) {
            $this->advance = $request->handle(auth()->user(), $this->project, $advance);
        } else {
            $request->revise(auth()->user(), $this->advance, $advance);
        }

        session()->flash('toast', 'Kasbon diajukan. Penyetuju sudah diberi tahu.');
        $this->redirectRoute('workforce.cash-advances.show', [$this->project, $this->advance]);
    }

    public function render(RequestCashAdvance $request): View
    {
        $day = WorkDate::parse($this->requested_on);
        $crew = ProjectWorker::query()
            ->whereBelongsTo($this->project)
            ->during($day?->min(today()) ?? today(), today())
            ->with('worker.position')
            ->get()
            ->unique('worker_id')
            ->sortBy(fn (ProjectWorker $member): string => mb_strtolower($member->worker->name));
        $member = $crew->firstWhere('worker_id', (int) $this->worker_id);

        return view('workforce::cash-advances.form', [
            'crew' => $crew,
            'payday' => $day === null ? null : $request->payday($this->project, $day),
            'worker' => $member?->worker,
            ...($member === null ? [] : $this->outlook($member->worker)),
        ])->title($this->advance === null ? 'Ajukan kasbon' : 'Ubah kasbon');
    }

    /**
     * What helps to decide how much this worker can repay.
     *
     * @return array{outstanding: BigDecimal, perWeek: ?BigDecimal, weeks: ?int, cap: string, workDays: int}
     */
    private function outlook(Worker $worker): array
    {
        $rules = WageRules::on(app(Settings::class), $this->project, today());
        $rate = app(WorkerRates::class)->on(today(), [$worker->id], $this->project)[$worker->id] ?? null;
        $outstanding = CashAdvances::total(app(CashAdvances::class)->open([$worker->id]));
        $asked = BigDecimal::of(IndonesianNumber::parse($this->amount) ?? '0');
        $perWeek = $rate === null ? null : $rules->cashAdvanceLimit(BigDecimal::of($rate)->multipliedBy($rules->workDays), BigDecimal::zero());

        return [
            'outstanding' => $outstanding,
            'perWeek' => $perWeek,
            'weeks' => $perWeek === null || $perWeek->isZero() || $asked->isZero() ? null : $outstanding->plus($asked)->dividedBy($perWeek, 0, RoundingMode::Up)->toInt(),
            'cap' => $rules->cashAdvanceCap,
            'workDays' => $rules->workDays,
        ];
    }
}
