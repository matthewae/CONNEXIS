<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Modules\Workforce\Actions\ChangePayroll;
use App\Modules\Workforce\Actions\PayPayslips;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\PayrollCalculator;
use App\Modules\Workforce\PayrollStatus;
use App\Modules\Workforce\Queries\PayrollChecks;
use App\Modules\Workforce\Queries\Payslips;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The wages of one week: the calculation, the approval, and the payment.
 */
class PayrollShow extends Component
{
    use ShowsBusinessRules;

    #[Locked]
    public Project $project;

    #[Locked]
    public PayrollPeriod $period;

    /** @var list<int|string> */
    public array $selected = [];

    public string $paid_on = '';

    public string $other_worker_id = '';

    public string $cancel_reason = '';

    public function mount(): void
    {
        $this->paid_on = today()->toDateString();

        if ($this->period->status === PayrollStatus::Approved) {
            $this->selected = array_map(strval(...), array_values($this->period->payslips()->whereNull('paid_on')->pluck('id')->all()));
        }
    }

    /**
     * @param  string  $fingerprint  of the amounts on the screen
     */
    public function submitForApproval(string $fingerprint, ChangePayroll $change): void
    {
        $change->submit(auth()->user(), $this->period, $fingerprint);

        $this->reload('Upah diajukan. Penyetuju sudah diberi tahu.');
    }

    public function pay(PayPayslips $pay): void
    {
        $data = $this->validate([
            'selected' => ['required', 'array', 'max:500'],
            'selected.*' => ['integer'],
            'paid_on' => ['required', 'date_format:Y-m-d'],
        ], [
            'selected.required' => 'Centang paling sedikit satu pekerja.',
            'paid_on.date_format' => 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.',
        ], ['paid_on' => 'tanggal pembayaran']);

        $pay->handle(auth()->user(), $this->period, array_values(array_map(intval(...), $data['selected'])), Carbon::createFromFormat('!Y-m-d', $data['paid_on']));

        $this->reload('Pembayaran '.count($data['selected']).' pekerja disimpan.');
    }

    public function openWorker(): void
    {
        $data = $this->validate(['other_worker_id' => ['required', 'integer']], ['other_worker_id.required' => 'Pilih pekerjanya dulu.']);

        $this->redirectRoute('workforce.payroll.payslip', [$this->project, $this->period, $data['other_worker_id']]);
    }

    public function cancel(ChangePayroll $change): void
    {
        $data = $this->validate(['cancel_reason' => ['required', 'string', 'max:300']], attributes: ['cancel_reason' => 'alasan']);

        $change->cancel(auth()->user(), $this->period, $data['cancel_reason']);

        $this->reload('Periode upah dibatalkan.');
    }

    public function render(WorkerAccess $access, Payslips $payslips, PayrollCalculator $calculator, PayrollChecks $checks): View
    {
        $user = auth()->user();
        abort_unless($this->period->project_id === $this->project->id, 404);

        $this->period->refresh()->setRelation('project', $this->project);
        $status = $this->period->status;
        $sheet = $payslips->of($this->period);
        $canManage = $access->holds($user, WorkerAccess::SET_WAGES, $this->project);
        $canChange = $canManage && $status->isEditable();
        $unpaid = $status === PayrollStatus::Approved ? $sheet->unpaid() : null;

        return view('workforce::payroll.show', [
            'sheet' => $sheet,
            'checks' => $status->isEditable() ? $checks->for($this->period, $calculator->rules($this->period)) : null,
            'isOver' => ! $this->period->ends_on->isAfter(today()),
            'canChange' => $canChange,
            'canPrint' => $status === PayrollStatus::Approved && $access->holds($user, WorkerAccess::EXPORT_WAGES, $this->project),
            'unpaid' => $unpaid,
            'canPay' => $unpaid !== null && $unpaid->payslips->isNotEmpty() && $access->canPay($user, $this->project),
            'canCancel' => match ($status) {
                PayrollStatus::Draft, PayrollStatus::Rejected => $canManage,
                PayrollStatus::Approved => $sheet->unpaid()->payslips->count() === $sheet->payslips->count() && $access->holds($user, WorkerAccess::APPROVE_WAGES, $this->project),
                default => false,
            },
            'others' => $canChange
                ? ProjectWorker::query()->whereBelongsTo($this->project)->whereNotIn('worker_id', $sheet->payslips->keys())->with('worker')->get()->unique('worker_id')->sortBy(fn (ProjectWorker $member): string => mb_strtolower($member->worker->name))
                : collect(),
            'canSeeAttendance' => $access->holds($user, WorkerAccess::VIEW, $this->project),
            'canSeeOvertime' => $access->holds($user, WorkerAccess::SEE_OVERTIME, $this->project),
        ])->title("Upah {$this->period->label()}");
    }

    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('workforce.payroll.show', [$this->project, $this->period]);
    }
}
