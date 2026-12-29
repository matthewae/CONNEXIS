<?php

namespace App\Modules\Workforce\Livewire;

use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Modules\Workforce\Actions\SettleCashAdvance;
use App\Modules\Workforce\CashAdvanceStatus;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One cash advance from the request until it is repaid.
 */
class CashAdvanceShow extends Component
{
    use ShowsBusinessRules;

    private const DATE_MESSAGE = 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.';

    #[Locked]
    public Project $project;

    #[Locked]
    public CashAdvance $advance;

    public string $paid_on = '';

    public string $repaid_amount = '';

    public string $repaid_on = '';

    public string $repaid_note = '';

    #[Locked]
    public ?int $cancelling = null;

    public string $repayment_reason = '';

    public string $cancel_reason = '';

    public function mount(): void
    {
        $this->paid_on = $this->repaid_on = today()->toDateString();
    }

    public function pay(SettleCashAdvance $settle): void
    {
        $data = $this->validate(['paid_on' => ['required', 'date_format:Y-m-d']], ['paid_on.date_format' => self::DATE_MESSAGE], ['paid_on' => 'tanggal pembayaran']);

        $settle->pay(auth()->user(), $this->project, [$this->advance->id], Carbon::createFromFormat('!Y-m-d', $data['paid_on']));

        $this->reload('Kasbon tercatat sudah dibayar. Potongannya mulai dihitung di upah berikutnya.');
    }

    public function repay(SettleCashAdvance $settle): void
    {
        $data = $this->validate([
            'repaid_amount' => ['required', new IndonesianDecimal(decimals: 0, exclusiveMin: true)],
            'repaid_on' => ['required', 'date_format:Y-m-d'],
            'repaid_note' => ['required', 'string', 'max:200'],
        ], ['repaid_on.date_format' => self::DATE_MESSAGE], ['repaid_amount' => 'jumlah', 'repaid_on' => 'tanggal', 'repaid_note' => 'keterangan']);

        $settle->repay(auth()->user(), $this->advance, (string) IndonesianNumber::parse($data['repaid_amount']), Carbon::createFromFormat('!Y-m-d', $data['repaid_on']), trim($data['repaid_note']));

        $this->reload('Pengembalian tunai disimpan.');
    }

    public function askToCancelRepayment(int $id): void
    {
        $this->cancelling = $id;
        $this->reset('repayment_reason');
        $this->resetValidation();
        $this->dispatch('open-dialog', name: 'cancel-repayment');
    }

    public function cancelRepayment(SettleCashAdvance $settle): void
    {
        $data = $this->validate(['repayment_reason' => ['required', 'string', 'max:300']], attributes: ['repayment_reason' => 'alasan']);

        $settle->cancelRepayment(auth()->user(), $this->advance, (int) $this->cancelling, $data['repayment_reason']);

        $this->reload('Pengembalian dibatalkan.');
    }

    public function cancel(SettleCashAdvance $settle): void
    {
        $data = $this->validate(['cancel_reason' => ['required', 'string', 'max:300']], attributes: ['cancel_reason' => 'alasan']);

        $settle->cancel(auth()->user(), $this->advance, $data['cancel_reason']);

        $this->reload('Kasbon dibatalkan.');
    }

    public function render(WorkerAccess $access): View
    {
        $user = auth()->user();
        abort_unless($this->advance->project_id === $this->project->id, 404);

        $this->advance->refresh()->setRelation('project', $this->project);
        $status = $this->advance->status;
        $canPay = $access->canPay($user, $this->project);

        return view('workforce::cash-advances.show', [
            'repayments' => $this->advance->repayments()->with('payslip.period.project')->orderBy('repaid_on')->orderBy('id')->get(),
            'canEdit' => $status->isEditable() && $this->project->status->isOpen() && $access->holds($user, WorkerAccess::SET_WAGES, $this->project),
            'canPrint' => in_array($status, [CashAdvanceStatus::Approved, CashAdvanceStatus::Paid], true) && $access->holds($user, WorkerAccess::EXPORT_WAGES, $this->project),
            'canPay' => $canPay && $status === CashAdvanceStatus::Approved,
            'canRepay' => $canPay && $status === CashAdvanceStatus::Paid,
            'canCancel' => match ($status) {
                CashAdvanceStatus::Draft, CashAdvanceStatus::Rejected, CashAdvanceStatus::Approved => $canPay,
                CashAdvanceStatus::Paid => $this->advance->repaid()->isZero() && $access->holds($user, WorkerAccess::APPROVE_WAGES, $this->project),
                default => false,
            },
            'canOpenWorkers' => $access->holds($user, WorkerAccess::VIEW, $this->project),
            'canOpenPayroll' => fn (Project $project): bool => $access->holds($user, WorkerAccess::SEE_WAGES, $project),
        ])->title("Kasbon {$this->advance->worker->name}");
    }

    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('workforce.cash-advances.show', [$this->project, $this->advance]);
    }
}
