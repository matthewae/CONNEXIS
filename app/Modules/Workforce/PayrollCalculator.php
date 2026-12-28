<?php

namespace App\Modules\Workforce;

use App\Core\Settings\Settings;
use App\Core\Support\IndonesianNumber;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\Models\CashAdvanceRepayment;
use App\Modules\Workforce\Models\Holiday;
use App\Modules\Workforce\Models\OvertimeCandidate;
use App\Modules\Workforce\Models\PayrollAdjustment;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\Models\PayslipLine;
use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Queries\CashAdvances;
use App\Modules\Workforce\Queries\UnpaidWork;
use App\Modules\Workforce\Queries\WorkerRates;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Turns attendance, overtime, adjustments, and cash advances into payslips. It reads only, so the page
 * of a period that is not submitted yet always shows the amounts of this moment.
 */
final class PayrollCalculator
{
    private const LATE = ' (periode sebelumnya)';

    public function __construct(
        private readonly Settings $settings,
        private readonly UnpaidWork $work,
        private readonly WorkerRates $rates,
        private readonly CashAdvances $advances,
    ) {}

    public function rules(PayrollPeriod $period): WageRules
    {
        return WageRules::on($this->settings, $period->loadMissing('project')->project, $period->ends_on);
    }

    public function calculate(PayrollPeriod $period): PayrollSheet
    {
        $rules = $this->rules($period);
        $attendances = $this->work->attendances($period, $rules->paidLeave);
        $overtime = $this->work->overtime($period);
        $adjustments = $period->adjustments()->orderBy('id')->get();
        $workers = Worker::query()
            ->whereKey([...$attendances->pluck('worker_id'), ...$overtime->pluck('worker_id'), ...$adjustments->pluck('worker_id')])
            ->with('position')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
        $workerIds = array_values($workers->modelKeys());
        $dates = $attendances->toBase()->map(fn (Attendance $attendance): Carbon => $attendance->work_date)
            ->merge($overtime->toBase()->map(fn (OvertimeCandidate $candidate): Carbon => $candidate->assignment->work_date))
            ->unique(fn (Carbon $date): string => $date->toDateString());
        $context = new PayrollContext(
            period: $period,
            rules: $rules,
            rates: $dates->mapWithKeys(fn (Carbon $date): array => [$date->toDateString() => $this->rates->on($date, $workerIds, $period->project)])->all(),
            daysOff: $this->daysOff($rules, $dates->all()),
            overtimePositions: $this->positionsOn($period, $overtime),
        );
        // Nobody misses work on a day on which nobody works, so leave on such a day is not paid.
        $attendances = $attendances->filter(fn (Attendance $attendance): bool => $attendance->status->isAtWork() || ! $context->isDayOff($attendance->work_date));
        $advances = $this->advances->open($workerIds, $period->pay_on);
        $positions = Position::query()->get()->keyBy('id');
        $payslips = new Collection;
        $problems = [];

        foreach ($workers as $worker) {
            [$payslip, $problem] = $this->payslip($context, $worker,
                $attendances->where('worker_id', $worker->id)->values(),
                $overtime->where('worker_id', $worker->id)->values(),
                $adjustments->where('worker_id', $worker->id)->values(),
                $advances->where('worker_id', $worker->id)->values());

            if ($problem === null && $payslip->lines->isEmpty()) {
                continue;
            }

            $payslip->lines->each(fn (PayslipLine $line) => $line->setRelation('position', $positions->get($line->position_id)));
            $payslips->put($worker->id, $payslip->setRelation('period', $period)->setRelation('worker', $worker));

            if ($problem !== null) {
                $problems[$worker->id] = $problem;
            }
        }

        return new PayrollSheet($payslips, $problems);
    }

    /**
     * @param  Collection<int, Attendance>  $attendances
     * @param  Collection<int, OvertimeCandidate>  $overtime
     * @param  Collection<int, PayrollAdjustment>  $adjustments
     * @param  Collection<int, CashAdvance>  $advances
     * @return array{Payslip, ?string} the payslip, and why it cannot be paid like this
     */
    private function payslip(PayrollContext $context, Worker $worker, Collection $attendances, Collection $overtime, Collection $adjustments, Collection $advances): array
    {
        $rules = $context->rules;
        $set = new PayslipLineSet;
        $withoutRate = [];

        foreach ($attendances as $attendance) {
            $rate = $context->rateOf($worker, $attendance->work_date);

            if ($rate === null) {
                $withoutRate[$attendance->work_date->toDateString()] = $attendance->work_date;
            } else {
                $this->addDay($context, $set, $attendance, $rate);
            }
        }

        foreach ($overtime as $candidate) {
            $date = $candidate->assignment->work_date;
            $rate = $context->rateOf($worker, $date);

            if ($rate === null) {
                $withoutRate[$date->toDateString()] = $date;

                continue;
            }

            foreach ($rules->overtime($rate, (int) $candidate->minutes, $context->isDayOff($date)) as $part) {
                $set->addHours(PayslipLineKind::Overtime, $part, $context->positionOf($candidate) ?? $worker->position_id, $this->suffix($context, $date));
            }
        }

        foreach ($adjustments as $adjustment) {
            if ($adjustment->kind->lineKind() !== null) {
                $set->add($adjustment->kind->lineKind(), $adjustment->note, '1', $adjustment->amount);
            }
        }

        $lines = $set->lines();
        $sum = fn (PayslipLineKind ...$kinds): BigDecimal => $lines
            ->filter(fn (PayslipLine $line): bool => in_array($line->kind, $kinds, true))
            ->reduce(fn (BigDecimal $sum, PayslipLine $line): BigDecimal => $sum->plus($line->amount), BigDecimal::zero());
        $attendanceEarnings = $sum(PayslipLineKind::Attendance, PayslipLineKind::Holiday, PayslipLineKind::Leave);
        $overtimeEarnings = $sum(PayslipLineKind::Overtime);
        $otherEarnings = $sum(PayslipLineKind::Addition);
        $otherDeductions = $sum(PayslipLineKind::Overpayment, PayslipLineKind::Deduction);
        $earnings = $attendanceEarnings->plus($overtimeEarnings)->plus($otherEarnings);
        $limit = $rules->cashAdvanceLimit($earnings, $otherDeductions);
        $chosen = $adjustments->firstWhere('kind', AdjustmentKind::CashAdvance);
        $repayments = $this->repayments($context->period, $advances, $chosen === null ? $limit : BigDecimal::min($limit, $chosen->amount));
        $repaid = $repayments->reduce(fn (BigDecimal $sum, CashAdvanceRepayment $repayment): BigDecimal => $sum->plus($repayment->amount), BigDecimal::zero());

        $payslip = (new Payslip([
            'worker_id' => $worker->id,
            'attendance_earnings' => (string) $attendanceEarnings,
            'overtime_earnings' => (string) $overtimeEarnings,
            'other_earnings' => (string) $otherEarnings,
            'other_deductions' => (string) $otherDeductions,
            'cash_advance_cap' => $rules->cashAdvanceCap,
            'cash_advance_before' => (string) CashAdvances::total($advances),
            'cash_advance_deduction' => (string) $repaid,
            'net_pay' => (string) $earnings->minus($otherDeductions)->minus($repaid),
        ]))
            ->setRelation('lines', $lines)
            ->setRelation('repayments', $repayments)
            ->setRelation('attendances', $attendances)
            ->setRelation('overtime', $overtime);

        return [$payslip, match (true) {
            $withoutRate !== [] => 'Tarif harian belum diisi untuk '.$this->dates($withoutRate),
            ! $rules->allowsDeductions($earnings, $otherDeductions) => "Potongannya melewati {$this->percentage($rules->deductionLimit)} dari pendapatan",
            default => null,
        }];
    }

    private function addDay(PayrollContext $context, PayslipLineSet $set, Attendance $attendance, string $rate): void
    {
        $suffix = $this->suffix($context, $attendance->work_date);

        if (! $attendance->status->isAtWork()) {
            $set->add(PayslipLineKind::Leave, $attendance->status->label().' tetap dibayar', '1', $rate, positionId: $attendance->position_id);
        } elseif ($context->rules->paysHolidayRates && $context->isDayOff($attendance->work_date)) {
            $set->addHours(PayslipLineKind::Holiday, $context->rules->holidayWork($rate, $attendance->day_fraction), $attendance->position_id, $suffix);
        } else {
            $set->add(PayslipLineKind::Attendance, "Kehadiran{$suffix}", $attendance->day_fraction, $rate, positionId: $attendance->position_id);
        }
    }

    /**
     * The oldest advances are repaid first.
     *
     * @param  Collection<int, CashAdvance>  $advances
     * @return Collection<int, CashAdvanceRepayment>
     */
    private function repayments(PayrollPeriod $period, Collection $advances, BigDecimal $available): Collection
    {
        $repayments = new Collection;

        foreach ($advances as $advance) {
            $amount = BigDecimal::min($available, $advance->outstanding());

            if ($amount->isPositive()) {
                $available = $available->minus($amount);
                $repayments->push((new CashAdvanceRepayment([
                    'cash_advance_id' => $advance->id,
                    'amount' => (string) $amount,
                    'repaid_on' => $period->pay_on,
                ]))->setRelation('cashAdvance', $advance));
            }
        }

        return $repayments;
    }

    /**
     * Rest days and public holidays among these dates.
     *
     * @param  array<int, Carbon>  $dates
     * @return array<string, true>
     */
    private function daysOff(WageRules $rules, array $dates): array
    {
        $holidays = Holiday::query()->whereIn('holiday_on', $dates)->get()->map(fn (Holiday $holiday): string => $holiday->holiday_on->toDateString())->all();
        $daysOff = array_filter($dates, fn (Carbon $date): bool => $rules->isRestDay($date) || in_array($date->toDateString(), $holidays, true));

        return array_fill_keys(array_map(fn (Carbon $date): string => $date->toDateString(), $daysOff), true);
    }

    /**
     * The position in which people worked overtime, by worker and date.
     *
     * @param  Collection<int, OvertimeCandidate>  $overtime
     * @return array<string, int>
     */
    private function positionsOn(PayrollPeriod $period, Collection $overtime): array
    {
        return Attendance::query()
            ->where('project_id', $period->project_id)
            ->whereIn('worker_id', $overtime->pluck('worker_id'))
            ->whereIn('work_date', $overtime->toBase()->map(fn (OvertimeCandidate $candidate): Carbon => $candidate->assignment->work_date)->unique()->values())
            ->get()
            ->mapWithKeys(fn (Attendance $attendance): array => ["{$attendance->worker_id}|{$attendance->work_date->toDateString()}" => $attendance->position_id])
            ->all();
    }

    private function suffix(PayrollContext $context, Carbon $date): string
    {
        return $date->isBefore($context->period->starts_on) ? self::LATE : '';
    }

    /**
     * @param  array<string, Carbon>  $dates
     */
    private function dates(array $dates): string
    {
        ksort($dates);

        return count($dates) > 2
            ? count($dates).' hari'
            : implode(' dan ', array_map(fn (Carbon $date): string => $date->translatedFormat('j M'), $dates));
    }

    private function percentage(string $value): string
    {
        return IndonesianNumber::format($value).'%';
    }
}
