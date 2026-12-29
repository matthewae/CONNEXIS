<?php

namespace App\Modules\Workforce\Queries;

use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\PayrollCalculator;
use App\Modules\Workforce\PayrollSheet;

/**
 * The payslips of a period: calculated while it can still change, and as they were stored afterwards.
 */
final class Payslips
{
    public function __construct(private readonly PayrollCalculator $calculator) {}

    public function of(PayrollPeriod $period): PayrollSheet
    {
        if ($period->status->isEditable()) {
            return $this->calculator->calculate($period);
        }

        return new PayrollSheet($period->payslips()
            ->with('worker.position', 'lines.position', 'repayments.cashAdvance.project', 'payer')
            ->get()
            ->sortBy(fn (Payslip $payslip): string => mb_strtolower($payslip->worker->name)."|{$payslip->worker_id}")
            ->each(fn (Payslip $payslip) => $payslip->setRelation('period', $period))
            ->keyBy('worker_id'));
    }
}
