<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportCatalog;
use App\Core\Settings\Settings;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Workforce\Actions\RequestCashAdvance;
use App\Modules\Workforce\Actions\SettleCashAdvance;
use App\Modules\Workforce\CashAdvanceStatus;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Queries\CashAdvances;
use App\Modules\Workforce\Reports\CashAdvanceReport;
use App\Modules\Workforce\WorkerAccess;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as BaseCollection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class CashAdvanceIndex extends Component
{
    use ShowsBusinessRules, WithPagination;

    #[Locked]
    public Project $project;

    #[Url(as: 'tampil')]
    public string $status = '';

    /** @var list<int|string> */
    public array $selected = [];

    public string $paid_on = '';

    public function mount(): void
    {
        $this->paid_on = today()->toDateString();
        $this->selected = array_map(strval(...), array_values($this->payable()->modelKeys()));
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function pay(SettleCashAdvance $settle): void
    {
        $data = $this->validate([
            'selected' => ['required', 'array', 'max:500'],
            'selected.*' => ['integer'],
            'paid_on' => ['required', 'date_format:Y-m-d'],
        ], [
            'selected.required' => 'Centang paling sedikit satu kasbon.',
            'paid_on.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
        ], ['paid_on' => 'tanggal pembayaran']);

        $paid = $settle->pay(auth()->user(), $this->project, array_values(array_map(intval(...), $data['selected'])), Carbon::createFromFormat('!Y-m-d', $data['paid_on']));

        session()->flash('toast', "{$paid->count()} kasbon tercatat sudah dibayar.");
        $this->redirectRoute('workforce.cash-advances.index', $this->project);
    }

    public function render(WorkerAccess $access, CashAdvances $advances, Settings $settings, RequestCashAdvance $request, ReportCatalog $reports): View
    {
        $user = auth()->user();
        $canPay = $access->canPay($user, $this->project);
        $payable = $canPay ? $this->payable() : new Collection;
        $owing = $this->owing($advances);

        return view('workforce::cash-advances.index', [
            'advances' => CashAdvance::query()
                ->whereBelongsTo($this->project)
                ->withRepaid()
                ->with('worker')
                ->when(CashAdvanceStatus::tryFrom($this->status), fn ($query, CashAdvanceStatus $status) => $query->where('status', $status))
                ->when($this->status === CashAdvanceStatus::Paid->value, fn ($query) => $query->whereIn('id', $this->unsettledIds()))
                ->orderByDesc('requested_on')
                ->orderByDesc('id')
                ->paginate(20),
            'statuses' => CashAdvanceStatus::cases(),
            'payable' => $payable,
            'owing' => $owing,
            'owed' => $owing->reduce(fn (BigDecimal $sum, array $row): BigDecimal => $sum->plus($row['amount']), BigDecimal::zero()),
            'cap' => (string) $settings->get('workforce.cash_advance.deduction_cap', $this->project),
            'payday' => $request->payday($this->project, today()),
            'canRequest' => $this->project->status->isOpen() && $access->holds($user, WorkerAccess::SET_WAGES, $this->project),
            'canPrint' => isset($reports->for(auth()->user(), $this->project)[CashAdvanceReport::KEY]),
        ])->title('Kasbon');
    }

    /**
     * Approved, and waiting for the money.
     *
     * @return Collection<int, CashAdvance>
     */
    private function payable(): Collection
    {
        return CashAdvance::query()
            ->whereBelongsTo($this->project)
            ->where('status', CashAdvanceStatus::Approved)
            ->with('worker.position')
            ->orderBy('pay_on')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return list<int>
     */
    private function unsettledIds(): array
    {
        return array_values(CashAdvance::query()
            ->whereBelongsTo($this->project)
            ->where('status', CashAdvanceStatus::Paid)
            ->withRepaid()
            ->get()
            ->reject(fn (CashAdvance $advance): bool => $advance->isSettled())
            ->modelKeys());
    }

    /**
     * What the crew of this project still owes, the largest amount first. Advances from other projects
     * count too, because they are deducted from the same wages.
     *
     * @return BaseCollection<int, array{name: string, amount: BigDecimal, project: BigDecimal}>
     */
    private function owing(CashAdvances $advances): BaseCollection
    {
        $here = CashAdvance::query()->whereBelongsTo($this->project)->where('status', CashAdvanceStatus::Paid)->pluck('worker_id');
        $crew = ProjectWorker::query()->whereBelongsTo($this->project)->during(today())->pluck('worker_id');

        return $advances->open(array_values($here->merge($crew)->unique()->all()))
            ->load('worker')
            ->groupBy('worker_id')
            ->toBase()
            ->map(fn (Collection $group): array => [
                'name' => $group->firstOrFail()->worker->name,
                'amount' => CashAdvances::total($group),
                'project' => CashAdvances::total($group->where('project_id', $this->project->id)),
            ])
            ->sort(fn (array $a, array $b): int => $b['amount']->compareTo($a['amount']))
            ->values();
    }
}
