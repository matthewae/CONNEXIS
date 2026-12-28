<?php

namespace App\Modules\Workforce\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\PayrollStatus;
use Illuminate\Database\Eloquent\Builder;

/**
 * Payslips of approved periods. A period belongs to the report that covers its last day, so no wage is
 * counted twice when a week lies in two months.
 */
final class ApprovedPayslips
{
    /**
     * By period, and within a period by the names of the workers.
     *
     * @return Builder<Payslip>
     */
    public function rows(Project $project, ReportFilter $filter): Builder
    {
        return $filter->matching(Payslip::query(), 'workers.name', 'workers.code')
            ->join('payroll_periods', 'payroll_periods.id', '=', 'payslips.payroll_period_id')
            ->join('workers', 'workers.id', '=', 'payslips.worker_id')
            ->where('payroll_periods.project_id', $project->id)
            ->where('payroll_periods.status', PayrollStatus::Approved)
            ->whereBetween('payroll_periods.ends_on', [$filter->from, $filter->until])
            ->select('payslips.*')
            ->with('period', 'worker.position', 'payer')
            ->orderBy('payroll_periods.ends_on')
            ->orderBy('payroll_periods.id')
            ->orderBy('workers.name')
            ->orderBy('payslips.id');
    }
}
