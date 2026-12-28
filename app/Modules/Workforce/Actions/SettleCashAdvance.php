<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Workforce\CashAdvanceStatus;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\Models\CashAdvanceRepayment;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\WageHistory;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The money of a cash advance: handing it over, getting it back outside of a payslip, and taking back
 * mistakes. What a worker owes changes only while that worker is locked, just like in a payroll.
 */
final class SettleCashAdvance
{
    public function __construct(
        private readonly WorkerAccess $access,
        private readonly WageHistory $history,
    ) {}

    /**
     * Records that the money was handed over. From that day on it is deducted from the wages.
     *
     * @param  list<int>  $advanceIds
     * @return Collection<int, CashAdvance>
     */
    public function pay(User $actor, Project $project, array $advanceIds, Carbon $paidOn): Collection
    {
        $this->ensureCanPay($actor, $project);

        return DB::transaction(function () use ($actor, $project, $advanceIds, $paidOn): Collection {
            $advances = $this->lock(CashAdvance::query()->whereBelongsTo($project)->whereKey($advanceIds)->pluck('worker_id')->all(), $advanceIds);

            if ($advances->isEmpty() || $advances->count() !== count($advanceIds) || $advances->contains(fn (CashAdvance $advance): bool => $advance->status !== CashAdvanceStatus::Approved)) {
                throw new BusinessRuleViolation('Salah satu kasbon ini sudah dibayar atau dibatalkan. Muat ulang halaman.');
            }

            foreach ($advances as $advance) {
                $this->ensureDate($paidOn, $advance->requested_on, "Kasbon {$advance->worker->name} diajukan ");
                $advance->update(['status' => CashAdvanceStatus::Paid, 'paid_on' => $paidOn, 'paid_by' => $actor->id]);
                $this->history->record($advance, 'paid', after: ['worker' => $advance->worker->auditLabel(), 'amount' => $advance->amount, 'paid_on' => $paidOn]);
            }

            return $advances;
        }, attempts: 3);
    }

    /**
     * The worker brings money back instead of waiting for the next wages.
     */
    public function repay(User $actor, CashAdvance $advance, string $amount, Carbon $repaidOn, string $note): CashAdvanceRepayment
    {
        $this->ensureCanPay($actor, $advance->loadMissing('project')->project);

        return DB::transaction(function () use ($actor, $advance, $amount, $repaidOn, $note): CashAdvanceRepayment {
            $advance = $this->lockOne($advance);
            $outstanding = $advance->outstanding();

            if ($outstanding->isLessThan($amount)) {
                throw new BusinessRuleViolation($outstanding->isZero()
                    ? 'Kasbon ini sudah tidak punya sisa.'
                    : 'Sisa kasbon ini tinggal '.IndonesianNumber::rupiah($outstanding).'.');
            }

            $this->ensureDate($repaidOn, $advance->paid_on ?? $advance->requested_on, 'Kasbon ini dibayar ');
            $repayment = $advance->repayments()->create(['amount' => $amount, 'repaid_on' => $repaidOn, 'note' => $note, 'created_by' => $actor->id]);
            $this->history->record($advance, 'repaid', after: ['repaid_amount' => $repayment->amount, 'repaid_on' => $repaidOn], note: $note);

            return $repayment;
        }, attempts: 3);
    }

    /**
     * Takes back money that was recorded by mistake. Deductions follow their payslip instead.
     */
    public function cancelRepayment(User $actor, CashAdvance $advance, int $repaymentId, string $reason): void
    {
        $this->ensureCanPay($actor, $advance->loadMissing('project')->project);

        DB::transaction(function () use ($advance, $repaymentId, $reason): void {
            $advance = $this->lockOne($advance);
            $repayment = $advance->repayments()->whereNull('payslip_id')->whereNull('cancelled_at')->find($repaymentId)
                ?? throw new BusinessRuleViolation('Pengembalian ini sudah dibatalkan. Muat ulang halaman.');
            $repayment->update(['cancelled_at' => now()]);
            $this->history->record($advance, 'repayment_cancelled', ['repaid_amount' => $repayment->amount, 'repaid_on' => $repayment->repaid_on], note: $reason);
        }, attempts: 3);
    }

    /**
     * Money that was handed over disappears from the books here, so that needs someone who approves wages.
     */
    public function cancel(User $actor, CashAdvance $advance, string $reason): void
    {
        DB::transaction(function () use ($actor, $advance, $reason): void {
            $advance = $this->lockOne($advance);

            if ($advance->status === CashAdvanceStatus::Paid) {
                $this->access->ensureIn($actor, WorkerAccess::APPROVE_WAGES, $advance->project);
            } else {
                $this->ensureCanPay($actor, $advance->project);
            }

            if ($advance->status === CashAdvanceStatus::Pending || $advance->status === CashAdvanceStatus::Cancelled) {
                throw new BusinessRuleViolation($advance->status === CashAdvanceStatus::Pending
                    ? 'Tarik pengajuannya dulu sebelum membatalkan kasbon.'
                    : 'Kasbon ini sudah dibatalkan.');
            }

            if (! $advance->repaid()->isZero()) {
                throw new BusinessRuleViolation('Kasbon ini sudah pernah dipotong atau dikembalikan, jadi tidak bisa dibatalkan. Catat sisanya sebagai pengembalian tunai.');
            }

            $advance->update(['status' => CashAdvanceStatus::Cancelled]);
            $this->history->record($advance, 'voided', note: $reason);
        }, attempts: 3);
    }

    private function lockOne(CashAdvance $advance): CashAdvance
    {
        return $this->lock([$advance->worker_id], [$advance->id])->firstOrFail();
    }

    /**
     * @param  array<int, int>  $workerIds
     * @param  list<int>  $advanceIds
     * @return Collection<int, CashAdvance>
     */
    private function lock(array $workerIds, array $advanceIds): Collection
    {
        Worker::query()->whereKey($workerIds)->orderBy('id')->lockForUpdate()->pluck('id');

        return CashAdvance::query()->with('project', 'worker')->whereKey($advanceIds)->whereIn('worker_id', $workerIds)->orderBy('id')->lockForUpdate()->get();
    }

    private function ensureDate(Carbon $date, Carbon $earliest, string $subject): void
    {
        if ($date->isAfter(today())) {
            throw new BusinessRuleViolation('Tanggal ini belum lewat.');
        }

        if ($date->isBefore($earliest)) {
            throw new BusinessRuleViolation("{$subject}{$earliest->translatedFormat('j F Y')}, jadi tanggal ini terlalu awal.");
        }
    }

    private function ensureCanPay(User $actor, Project $project): void
    {
        if (! $this->access->canPay($actor, $project)) {
            throw new AuthorizationException;
        }
    }
}
