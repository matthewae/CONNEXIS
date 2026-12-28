<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Approval\Actions\SubmitForApproval;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Workforce\AdjustmentKind;
use App\Modules\Workforce\Models\PayrollAdjustment;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\PayrollCalculator;
use App\Modules\Workforce\PayrollStatus;
use App\Modules\Workforce\WageHistory;
use App\Modules\Workforce\WorkerAccess;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Everything that happens to a payroll period before the money is handed over. Each change locks the
 * period first and the workers after that.
 */
final class ChangePayroll
{
    public function __construct(
        private readonly WorkerAccess $access,
        private readonly PayrollCalculator $calculator,
        private readonly PayrollWriter $writer,
        private readonly SubmitForApproval $submit,
        private readonly WageHistory $history,
    ) {}

    public function adjust(User $actor, PayrollPeriod $period, int $workerId, AdjustmentKind $kind, string $amount, string $note): PayrollAdjustment
    {
        return $this->change($actor, $period, function (PayrollPeriod $period) use ($actor, $workerId, $kind, $amount, $note): PayrollAdjustment {
            // Someone who left the project may still receive what was forgotten.
            if (ProjectWorker::query()->where('project_id', $period->project_id)->where('worker_id', $workerId)->doesntExist()) {
                throw new BusinessRuleViolation('Pekerja ini tidak pernah terdaftar di proyek ini.');
            }

            // There can be many additions, but only one limit.
            if ($kind === AdjustmentKind::CashAdvance) {
                $period->adjustments()->where('worker_id', $workerId)->where('kind', $kind)->delete();
            }

            $adjustment = $period->adjustments()->create([
                'worker_id' => $workerId,
                'kind' => $kind,
                'amount' => $amount,
                'note' => $note,
                'created_by' => $actor->id,
            ]);
            $this->history->record($period, 'adjusted', after: ['adjustment' => $this->describe($adjustment)], note: $note);

            return $adjustment;
        });
    }

    public function removeAdjustment(User $actor, PayrollPeriod $period, int $adjustmentId): void
    {
        $this->change($actor, $period, function (PayrollPeriod $period) use ($adjustmentId): void {
            $adjustment = $period->adjustments()->find($adjustmentId)
                ?? throw new BusinessRuleViolation('Penyesuaian ini sudah dihapus. Muat ulang halaman.');
            $this->history->record($period, 'adjusted', ['adjustment' => $this->describe($adjustment)]);
            $adjustment->delete();
        });
    }

    /**
     * Stores the payslips and sends them to the approver.
     *
     * @param  string  $fingerprint  of the amounts that the user has seen
     */
    public function submit(User $actor, PayrollPeriod $period, string $fingerprint): void
    {
        $this->change($actor, $period, function (PayrollPeriod $period) use ($actor, $fingerprint): void {
            if ($period->ends_on->isAfter(today())) {
                throw new BusinessRuleViolation("Periode ini baru selesai {$period->ends_on->translatedFormat('j F Y')}. Ajukan pada atau setelah hari itu.");
            }

            $workerIds = $this->calculator->calculate($period)->payslips->pluck('worker_id')->all();
            Worker::query()->whereKey($workerIds)->orderBy('id')->lockForUpdate()->pluck('id');
            // Nobody can change the days or the cash advances of these workers from here on.
            $sheet = $this->calculator->calculate($period);

            if ($sheet->payslips->isEmpty()) {
                throw new BusinessRuleViolation('Belum ada upah yang bisa dibayar di periode ini.');
            }

            if ($sheet->problems !== []) {
                $workerId = array_key_first($sheet->problems);

                throw new BusinessRuleViolation("{$sheet->problems[$workerId]}: {$sheet->payslips[$workerId]->worker->name}.");
            }

            if ($sheet->fingerprint() !== $fingerprint) {
                throw new BusinessRuleViolation('Absensi, lembur, atau kasbon baru saja berubah, jadi jumlahnya lain. Muat ulang halaman dan periksa sekali lagi.');
            }

            $this->writer->store($actor, $period, $sheet);
            $this->submit->handle($actor, $period);
            $period->update(['status' => PayrollStatus::Pending]);
            $this->history->record($period, 'calculated', after: [
                'workers' => $sheet->payslips->count().' orang',
                'wage_total' => (string) $sheet->earnings(),
                'cash_advance_total' => (string) $sheet->cashAdvances(),
                'net_total' => (string) $sheet->netPay(),
            ]);
        });
    }

    /**
     * An approved period can only be taken back while nobody was paid. After that, mistakes are put
     * right in the next period.
     */
    public function cancel(User $actor, PayrollPeriod $period, string $reason): void
    {
        DB::transaction(function () use ($actor, $period, $reason): void {
            $period = $this->lock($period);
            $isApproved = $period->status === PayrollStatus::Approved;
            $this->access->ensureIn($actor, match (true) {
                $isApproved => WorkerAccess::APPROVE_WAGES,
                $period->status->isEditable() => WorkerAccess::SET_WAGES,
                default => WorkerAccess::SEE_WAGES,
            }, $period->project);

            if ($period->status === PayrollStatus::Pending || $period->status === PayrollStatus::Cancelled) {
                throw new BusinessRuleViolation($period->status === PayrollStatus::Pending
                    ? 'Tarik pengajuannya dulu sebelum membatalkan periode ini.'
                    : 'Periode ini sudah dibatalkan.');
            }

            if ($isApproved) {
                if ($period->payslips()->whereNotNull('paid_on')->exists()) {
                    throw new BusinessRuleViolation('Sebagian upah periode ini sudah dibayar, jadi tidak bisa dibatalkan. Perbaiki lewat penyesuaian di periode berikutnya.');
                }

                Worker::query()->whereKey($period->payslips()->pluck('worker_id'))->orderBy('id')->lockForUpdate()->pluck('id');
                $this->writer->reverse($actor, $period);
            }

            $period->update(['status' => PayrollStatus::Cancelled]);
            $this->history->record($period, 'voided', note: $reason);
        }, attempts: 3);
    }

    /**
     * @template TResult
     *
     * @param  Closure(PayrollPeriod): TResult  $change
     * @return TResult
     */
    private function change(User $actor, PayrollPeriod $period, Closure $change): mixed
    {
        return DB::transaction(function () use ($actor, $period, $change): mixed {
            $period = $this->lock($period);
            $this->access->ensureIn($actor, WorkerAccess::SET_WAGES, $period->project);

            if (! $period->status->isEditable()) {
                throw new BusinessRuleViolation($period->status === PayrollStatus::Pending
                    ? 'Upah periode ini sedang menunggu persetujuan. Tarik pengajuannya dulu bila perlu diubah.'
                    : 'Upah periode ini sudah diputuskan, jadi tidak bisa diubah lagi.');
            }

            return $change($period);
        }, attempts: 3);
    }

    private function lock(PayrollPeriod $period): PayrollPeriod
    {
        return PayrollPeriod::query()->with('project')->lockForUpdate()->findOrFail($period->id);
    }

    private function describe(PayrollAdjustment $adjustment): string
    {
        return "{$adjustment->kind->label()} {$adjustment->loadMissing('worker')->worker->auditLabel()}: ".IndonesianNumber::rupiah($adjustment->amount);
    }
}
