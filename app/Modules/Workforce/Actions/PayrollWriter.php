<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Costing\CostLabel;
use App\Core\Costing\CostLine;
use App\Core\Costing\CostRecorder;
use App\Models\User;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\CashAdvanceRepayment;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\Models\PayslipLine;
use App\Modules\Workforce\PayrollSheet;
use App\Modules\Workforce\PayslipLineKind;
use App\Modules\Workforce\WorkforceCostSource;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;

/**
 * Stores payslips and everything that belongs to them. Call it inside a transaction that has locked the
 * period, and the workers when payslips are stored.
 *
 * A day, an overtime, or a cash advance names the payslip that took it, so no second payslip can.
 */
final class PayrollWriter
{
    private const MODULE = 'workforce';

    public function __construct(private readonly CostRecorder $costs) {}

    public function store(User $actor, PayrollPeriod $period, PayrollSheet $sheet): void
    {
        foreach ($sheet->payslips as $payslip) {
            $payslip->payroll_period_id = $period->id;
            $payslip->save();
            $payslip->lines()->saveMany($payslip->lines);
            $payslip->repayments->each(fn (CashAdvanceRepayment $repayment) => $repayment->fill(['created_by' => $actor->id]));
            $payslip->repayments()->saveMany($payslip->repayments);
            Attendance::query()->whereKey($payslip->attendances->modelKeys())->update(['payslip_id' => $payslip->id]);
            OvertimeCandidate::query()->whereKey($payslip->overtime->modelKeys())->update(['payslip_id' => $payslip->id]);
        }
    }

    /**
     * Forgets the payslips of a period that was not approved. They were only a proposal.
     */
    public function withdraw(PayrollPeriod $period): void
    {
        $this->release($period);
        $payslipIds = $period->payslips()->pluck('id');
        CashAdvanceRepayment::query()->whereIn('payslip_id', $payslipIds)->delete();
        PayslipLine::query()->whereIn('payslip_id', $payslipIds)->delete();
        $period->payslips()->delete();
    }

    /**
     * Takes back an approved period. Its payslips stay, so that people can see what was cancelled. The
     * costs go on the day on which they came, because the same week is calculated again on that day.
     */
    public function reverse(User $actor, PayrollPeriod $period): void
    {
        $this->costs->reverse($actor, $period, $period->ends_on);
        $this->release($period);
        CashAdvanceRepayment::query()
            ->whereIn('payslip_id', $period->payslips()->select('id'))
            ->update(['cancelled_at' => now()]);
    }

    /**
     * Wages by position, without names, because clients read the descriptions too.
     */
    public function recordCosts(User $actor, PayrollPeriod $period): void
    {
        $lines = PayslipLine::query()
            ->whereIn('payslip_id', $period->payslips()->select('id'))
            ->with('position')
            ->orderBy('id')
            ->get();

        $costs = $lines
            ->filter(fn (PayslipLine $line): bool => $line->kind !== PayslipLineKind::Deduction)
            ->groupBy(fn (PayslipLine $line): string => "{$line->position?->name}|{$line->kind->position()}")
            ->sortKeys()
            ->map(fn (Collection $group): CostLine => $this->costOf($group))
            ->values()
            ->all();

        $this->costs->record($actor, $period->loadMissing('project')->project, self::MODULE, $period, $period->ends_on, $costs);
    }

    /**
     * @param  Collection<int, PayslipLine>  $lines  of the same kind and position
     */
    private function costOf(Collection $lines): CostLine
    {
        $sum = fn (string $column): string => (string) $lines->reduce(fn (BigDecimal $sum, PayslipLine $line): BigDecimal => $sum->plus($line->{$column}), BigDecimal::zero());
        $kind = $lines->firstOrFail()->kind;
        $position = (string) $lines->firstOrFail()->position?->name;

        return match ($kind) {
            PayslipLineKind::Attendance => new CostLine(CostLabel::of($position, 'hari kerja'), $sum('quantity'), $sum('amount')),
            PayslipLineKind::Holiday => new CostLine(CostLabel::of($position, 'jam kerja di hari libur'), $sum('quantity'), $sum('amount')),
            PayslipLineKind::Overtime => new CostLine(CostLabel::of($position, 'jam lembur'), $sum('quantity'), $sum('amount')),
            PayslipLineKind::Leave => new CostLine(CostLabel::of($position, WorkforceCostSource::PAID_LEAVE), $sum('quantity'), $sum('amount'), isChargeable: false),
            PayslipLineKind::Addition, PayslipLineKind::Deduction => new CostLine('Tambahan upah', '1', $sum('amount'), isChargeable: false),
            PayslipLineKind::Overpayment => new CostLine('Kelebihan bayar upah yang ditarik kembali', '-1', (string) BigDecimal::of($sum('amount'))->negated(), isChargeable: false),
        };
    }

    private function release(PayrollPeriod $period): void
    {
        $payslips = Payslip::query()->where('payroll_period_id', $period->id)->select('id');
        Attendance::query()->whereIn('payslip_id', $payslips->clone())->update(['payslip_id' => null]);
        OvertimeCandidate::query()->whereIn('payslip_id', $payslips->clone())->update(['payslip_id' => null]);
    }
}
