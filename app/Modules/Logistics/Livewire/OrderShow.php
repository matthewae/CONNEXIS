<?php

namespace App\Modules\Logistics\Livewire;

use App\Core\Access\PermissionHolders;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\CompanyProfile;
use App\Core\Support\IndonesianNumber;
use App\Core\Support\Livewire\ShowsBusinessRules;
use App\Core\Support\Rules\IndonesianDecimal;
use App\Models\User;
use App\Modules\Logistics\Actions\ChangeOrder;
use App\Modules\Logistics\Actions\CompleteOrder;
use App\Modules\Logistics\Actions\SettleOrder;
use App\Modules\Logistics\LogisticsAccess;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\PaymentMethod;
use App\Modules\Logistics\TransportStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One order from the request until it is paid.
 */
class OrderShow extends Component
{
    use ShowsBusinessRules;

    private const DATE_MESSAGE = 'Tulis tanggal sebagai hari/bulan/tahun, misalnya 04/01/2027.';

    #[Locked]
    public Project $project;

    #[Locked]
    public TransportOrder $order;

    public string $cancel_reason = '';

    public string $completed_on = '';

    /** @var array<int, string> what was moved per line */
    public array $actual = [];

    public string $vehicle_number = '';

    public string $completion_notes = '';

    public string $reopen_reason = '';

    #[Locked]
    public bool $isRefund = false;

    public string $amount = '';

    public string $paid_on = '';

    public string $method = PaymentMethod::Transfer->value;

    public string $payment_notes = '';

    #[Locked]
    public ?int $cancellingId = null;

    public string $payment_reason = '';

    public function submitForApproval(ChangeOrder $change): void
    {
        $change->submit(auth()->user(), $this->order);

        $this->reload('Order diajukan. Penyetuju sudah diberi tahu.');
    }

    public function cancel(ChangeOrder $change): void
    {
        $data = $this->validate(['cancel_reason' => ['required', 'string', 'max:300']], attributes: ['cancel_reason' => 'alasan']);

        $change->cancel(auth()->user(), $this->order, $data['cancel_reason']);

        $this->reload('Order dibatalkan.');
    }

    public function openCompletion(): void
    {
        $this->resetValidation();
        $this->fill([
            'completed_on' => $this->order->transported_on->min(today())->toDateString(),
            'vehicle_number' => (string) $this->order->vehicle_number,
            'completion_notes' => '',
            'actual' => $this->order->lines()->pluck('id')->mapWithKeys(fn (int $id): array => [$id => ''])->all(),
        ]);
        $this->dispatch('open-dialog', name: 'complete');
    }

    public function complete(CompleteOrder $complete): void
    {
        $data = $this->validate([
            'completed_on' => ['required', 'date_format:Y-m-d'],
            'actual.*' => ['required', new IndonesianDecimal(max: '9999999', decimals: 4)],
            'vehicle_number' => ['nullable', 'string', 'max:100'],
            'completion_notes' => ['nullable', 'string', 'max:300'],
        ], ['completed_on.date_format' => self::DATE_MESSAGE, 'actual.*.required' => 'Tulis 0 bila tidak jadi diangkut.'], [
            'completed_on' => 'tanggal', 'actual.*' => 'volume', 'vehicle_number' => 'nomor kendaraan', 'completion_notes' => 'keterangan',
        ]);

        $complete->handle(
            auth()->user(),
            $this->order,
            Carbon::createFromFormat('!Y-m-d', $data['completed_on']),
            array_map(fn (string $quantity): string => (string) IndonesianNumber::parse($quantity), $data['actual'] ?? []),
            trim((string) $data['vehicle_number']) ?: null,
            trim((string) $data['completion_notes']) ?: null,
        );

        $this->reload('Volume dicatat. Biayanya sudah masuk ke proyek.');
    }

    public function reopen(CompleteOrder $complete): void
    {
        $data = $this->validate(['reopen_reason' => ['required', 'string', 'max:300']], attributes: ['reopen_reason' => 'alasan']);

        $complete->reopen(auth()->user(), $this->order, $data['reopen_reason']);

        $this->reload('Catatan volume dibatalkan. Volumenya bisa dicatat ulang.');
    }

    public function openPayment(bool $isRefund, LogisticsAccess $access): void
    {
        abort_unless($access->canPay(auth()->user(), $this->project), 403);

        $this->resetValidation();
        $this->fill([
            'isRefund' => $isRefund,
            'amount' => IndonesianNumber::format($isRefund ? $this->order->refundable() : $this->order->unpaid()),
            'paid_on' => today()->toDateString(),
            'payment_notes' => '',
        ]);
        $this->dispatch('open-dialog', name: 'payment');
    }

    public function recordPayment(SettleOrder $settle): void
    {
        $data = $this->validate([
            'amount' => ['required', new IndonesianDecimal(exclusiveMin: true)],
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'payment_notes' => ['nullable', 'string', 'max:200'],
        ], ['paid_on.date_format' => self::DATE_MESSAGE], ['amount' => 'jumlah', 'paid_on' => 'tanggal', 'method' => 'cara bayar', 'payment_notes' => 'keterangan']);

        $payment = [
            auth()->user(),
            $this->order,
            (string) IndonesianNumber::parse($data['amount']),
            Carbon::createFromFormat('!Y-m-d', $data['paid_on']),
            PaymentMethod::from($data['method']),
            trim((string) $data['payment_notes']) ?: null,
        ];
        $this->isRefund ? $settle->refund(...$payment) : $settle->pay(...$payment);

        $this->reload($this->isRefund ? 'Uang kembali dicatat.' : 'Pembayaran dicatat. Buktinya bisa dilampirkan di halaman ini.');
    }

    public function openPaymentCancellation(int $paymentId): void
    {
        $this->authorize(LogisticsAccess::APPROVE, $this->project);
        $this->resetValidation();
        $this->cancellingId = $this->order->payments()->findOrFail($paymentId)->id;
        $this->payment_reason = '';
        $this->dispatch('open-dialog', name: 'cancel-payment');
    }

    public function cancelPayment(SettleOrder $settle): void
    {
        $data = $this->validate(['payment_reason' => ['required', 'string', 'max:300']], attributes: ['payment_reason' => 'alasan']);

        $settle->cancel(auth()->user(), $this->order->payments()->findOrFail($this->cancellingId), $data['payment_reason']);

        $this->reload('Catatan pembayaran dibatalkan.');
    }

    public function render(LogisticsAccess $access, CompanyProfile $company, PermissionHolders $holders): View
    {
        $user = auth()->user();
        abort_unless($this->order->project_id === $this->project->id && $this->order->setRelation('project', $this->project)->canBeOpenedBy($user), 404);

        $this->order->load('type', 'vendor', 'author', 'finisher', 'lines.unit');
        $status = $this->order->status;
        $canSeeRates = $access->holds($user, LogisticsAccess::SEE_RATES, $this->project);
        $canManage = $access->holds($user, LogisticsAccess::MANAGE, $this->project);
        $canApprove = $access->holds($user, LogisticsAccess::APPROVE, $this->project);
        $canPay = $status->isIssued() && $access->canPay($user, $this->project);

        return view('logistics::orders.show', [
            'canSeeRates' => $canSeeRates,
            'canEdit' => $access->canEdit($user, $this->order, $this->project) && $this->project->status->isOpen(),
            'canSubmit' => $canManage && $canSeeRates && in_array($status, [TransportStatus::Draft, TransportStatus::Rejected], true),
            'canComplete' => $status === TransportStatus::Approved && $access->canComplete($user, $this->project),
            'canReopen' => $status === TransportStatus::Completed && $canApprove,
            'canCancel' => $canManage && ($status->isEditable() || $status === TransportStatus::Approved),
            'canPay' => $canPay && $this->order->unpaid()->isPositive(),
            'canRefund' => $canPay && $this->order->refundable()->isPositive(),
            'canCancelPayments' => $canPay && $canApprove,
            'canPrint' => $status->isIssued() && $access->canPrint($user, $this->project),
            'canPrintRates' => $status->isIssued() && $access->canPrintRates($user, $this->project),
            'payments' => $canSeeRates ? $this->order->payments()->with('author')->orderBy('paid_on')->orderBy('id')->get() : collect(),
            'isWithoutOfficer' => $status === TransportStatus::Requested && $holders->of(LogisticsAccess::MANAGE, $this->project)->doesntContain(fn (User $holder): bool => $holder->can(LogisticsAccess::SEE_RATES, $this->project)),
            'methods' => PaymentMethod::cases(),
            'isCompanyUnnamed' => $company->name() === '',
        ])->title($this->order->number);
    }

    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('logistics.orders.show', [$this->project, $this->order]);
    }
}
