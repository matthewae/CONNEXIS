<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Workforce\Actions\ChangePayroll;
use App\Modules\Workforce\Actions\PayPayslips;
use App\Modules\Workforce\AdjustmentKind;
use App\Modules\Workforce\Models\Holiday;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\PayrollCalculator;
use App\Modules\Workforce\PayrollSheet;
use App\Modules\Workforce\PayrollStatus;
use App\Modules\Workforce\Queries\Payslips;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * How the wage of one worker in one period was calculated, line by line.
 */
class PayslipShow extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public PayrollPeriod $period;

    #[Locked]
    public Worker $worker;

    public string $kind = AdjustmentKind::Addition->value;

    public string $amount = '';

    public string $note = '';

    public string $undo_reason = '';

    public function adjust(ChangePayroll $change): void
    {
        $data = $this->validate([
            'kind' => ['required', Rule::enum(AdjustmentKind::class)],
            // A limit of zero skips the deduction for a week.
            'amount' => ['required', new IndonesianDecimal(max: '1000000000', decimals: 0, exclusiveMin: $this->kind !== AdjustmentKind::CashAdvance->value)],
            'note' => ['required', 'string', 'max:200'],
        ], attributes: ['kind' => 'jenis', 'amount' => 'jumlah', 'note' => 'keterangan']);

        $change->adjust(auth()->user(), $this->period, $this->worker->id, AdjustmentKind::from($data['kind']), (string) IndonesianNumber::parse($data['amount']), trim($data['note']));

        $this->reset('kind', 'amount', 'note');
        $this->toast('Penyesuaian disimpan dan upahnya dihitung ulang.');
    }

    public function removeAdjustment(int $id, ChangePayroll $change): void
    {
        $change->removeAdjustment(auth()->user(), $this->period, $id);

        $this->toast('Penyesuaian dihapus dan upahnya dihitung ulang.');
    }

    public function undoPayment(int $payslipId, PayPayslips $pay): void
    {
        $data = $this->validate(['undo_reason' => ['required', 'string', 'max:300']], attributes: ['undo_reason' => 'alasan']);

        $pay->undo(auth()->user(), $this->period, $payslipId, $data['undo_reason']);

        session()->flash('toast', 'Catatan pembayaran dibatalkan.');
        $this->redirectRoute('workforce.payroll.payslip', [$this->project, $this->period, $this->worker]);
    }

    public function render(WorkerAccess $access, Payslips $payslips, PayrollCalculator $calculator): View
    {
        $user = auth()->user();
        abort_unless($this->period->project_id === $this->project->id, 404);
        abort_unless(ProjectWorker::query()->whereBelongsTo($this->project)->whereBelongsTo($this->worker)->exists(), 404);

        $this->period->refresh()->setRelation('project', $this->project);
        $sheet = $payslips->of($this->period);
        $payslip = $sheet->payslips->get($this->worker->id);
        $canChange = $this->period->status->isEditable() && $access->holds($user, WorkerAccess::SET_WAGES, $this->project);

        if ($payslip?->exists) {
            $payslip->load('attendances', 'overtime.assignment');
        }

        return view('workforce::payroll.payslip', [
            'payslip' => $payslip,
            'problem' => $sheet->problems[$this->worker->id] ?? null,
            'rules' => $calculator->rules($this->period),
            'days' => $payslip === null ? collect() : $this->days($payslip),
            'adjustments' => $this->period->adjustments()->whereBelongsTo($this->worker)->orderBy('id')->get(),
            'kinds' => AdjustmentKind::cases(),
            'canChange' => $canChange,
            'canPrint' => $payslip !== null && $this->period->status === PayrollStatus::Approved && $access->holds($user, WorkerAccess::EXPORT_WAGES, $this->project),
            'canUndoPayment' => $payslip?->paid_on !== null && $this->period->status === PayrollStatus::Approved && $access->canPay($user, $this->project),
            'canOpenWorkers' => $access->holds($user, WorkerAccess::VIEW, $this->project),
            'canOpenAdvance' => fn (int $projectId): bool => $projectId === $this->project->id,
            ...$this->neighbours($sheet),
        ])->title("Slip upah {$this->worker->name}");
    }

    /**
     * @return Collection<string, array{date: Carbon, holiday: ?string, status: ?string, minutes: int}>
     */
    private function days(Payslip $payslip): Collection
    {
        $days = [];

        foreach ($payslip->attendances as $attendance) {
            $days[$attendance->work_date->toDateString()] = ['date' => $attendance->work_date, 'status' => $attendance->status->label(), 'minutes' => 0];
        }

        foreach ($payslip->overtime as $candidate) {
            $date = $candidate->assignment->work_date;
            $day = $days[$date->toDateString()] ?? ['date' => $date, 'status' => null, 'minutes' => 0];
            $days[$date->toDateString()] = [...$day, 'minutes' => $day['minutes'] + (int) $candidate->minutes];
        }

        $holidays = Holiday::query()->whereIn('holiday_on', array_keys($days))->get()->mapWithKeys(fn (Holiday $holiday): array => [$holiday->holiday_on->toDateString() => $holiday->name]);

        return collect($days)->map(fn (array $day, string $date): array => [...$day, 'holiday' => $holidays->get($date)])->sortKeys();
    }

    /**
     * The payslips before and after this one, for whoever checks them all.
     *
     * @return array{previous: ?Worker, next: ?Worker}
     */
    private function neighbours(PayrollSheet $sheet): array
    {
        $ids = $sheet->payslips->keys()->all();
        $position = array_search($this->worker->id, $ids, true);

        return [
            'previous' => $position === false ? null : $sheet->payslips->get($ids[$position - 1] ?? 0)?->worker,
            'next' => $position === false ? null : $sheet->payslips->get($ids[$position + 1] ?? 0)?->worker,
        ];
    }
}
