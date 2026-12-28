<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\PayrollStatus;
use App\Modules\Workforce\WageHistory;
use App\Modules\Workforce\WorkerAccess;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records that wages were handed over. Every change locks the period, so nobody is paid twice.
 */
final class PayPayslips
{
    public function __construct(
        private readonly WorkerAccess $access,
        private readonly WageHistory $history,
    ) {}

    /**
     * @param  list<int>  $payslipIds
     */
    public function handle(User $actor, PayrollPeriod $period, array $payslipIds, Carbon $paidOn): void
    {
        $this->change($actor, $period, function (PayrollPeriod $period) use ($actor, $payslipIds, $paidOn): void {
            $payslips = $period->payslips()->whereKey($payslipIds)->whereNull('paid_on')->with('worker')->get();

            if ($payslips->isEmpty() || $payslips->count() !== count($payslipIds)) {
                throw new BusinessRuleViolation('Salah satu upah ini sudah tercatat dibayar. Muat ulang halaman.');
            }

            if ($paidOn->isAfter(today())) {
                throw new BusinessRuleViolation('Tanggal pembayaran belum lewat.');
            }

            if ($paidOn->isBefore($period->ends_on)) {
                throw new BusinessRuleViolation("Periode ini selesai {$period->ends_on->translatedFormat('j F Y')}, jadi tanggal pembayaran tidak bisa sebelum itu.");
            }

            $payslips->each(fn (Payslip $payslip) => $payslip->update(['paid_on' => $paidOn, 'paid_by' => $actor->id]));
            $this->history->record($period, 'paid', after: [
                'workers' => $payslips->map(fn (Payslip $payslip): string => $payslip->worker->auditLabel())->all(),
                'paid_on' => $paidOn,
            ]);
        });
    }

    /**
     * Someone was marked as paid by mistake.
     */
    public function undo(User $actor, PayrollPeriod $period, int $payslipId, string $reason): void
    {
        $this->change($actor, $period, function (PayrollPeriod $period) use ($payslipId, $reason): void {
            $payslip = $period->payslips()->whereNotNull('paid_on')->with('worker')->find($payslipId)
                ?? throw new BusinessRuleViolation('Upah ini belum tercatat dibayar. Muat ulang halaman.');
            $this->history->record($period, 'payment_cancelled', ['workers' => [$payslip->worker->auditLabel()], 'paid_on' => $payslip->paid_on], note: $reason);
            $payslip->update(['paid_on' => null, 'paid_by' => null]);
        });
    }

    /**
     * @param  Closure(PayrollPeriod): void  $change
     */
    private function change(User $actor, PayrollPeriod $period, Closure $change): void
    {
        DB::transaction(function () use ($actor, $period, $change): void {
            $period = PayrollPeriod::query()->with('project')->lockForUpdate()->findOrFail($period->id);

            if (! $this->access->canPay($actor, $period->project)) {
                throw new AuthorizationException;
            }

            if ($period->status !== PayrollStatus::Approved) {
                throw new BusinessRuleViolation('Upah baru bisa dibayar setelah periodenya disetujui.');
            }

            $change($period);
        }, attempts: 3);
    }
}
