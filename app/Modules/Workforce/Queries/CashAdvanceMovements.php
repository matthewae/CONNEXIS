<?php

namespace App\Modules\Workforce\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Modules\Workforce\CashAdvanceStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Cash advances of a project as a cash book: the money that workers received, and the money that came
 * back from their wages or in cash.
 */
final class CashAdvanceMovements
{
    public const PAID = 'paid';

    public const DEDUCTED = 'deducted';

    public const RETURNED = 'returned';

    /**
     * What happened in the period, in the order of the dates. Columns: worker_id, worker_name, worker_code,
     * number, occurred_on, kind, note, given, repaid.
     *
     * The note of a deduction is the number of the payroll period. It is null for wages of another project,
     * because the reader may not know that one.
     */
    public function rows(Project $project, ReportFilter $filter): Builder
    {
        return $this->movements($project, $filter)
            ->where('movements.occurred_on', '>=', $filter->from)
            ->select('movements.*', 'workers.name as worker_name', 'workers.code as worker_code')
            ->orderBy('movements.occurred_on')
            ->orderBy('workers.name')
            ->orderBy('movements.advance_id')
            ->orderByDesc('movements.given');
    }

    /**
     * One row for every worker who owed something in the period. Columns: worker_id, worker_name, worker_code,
     * position_name, owed_before, given, deducted, returned, owed_after.
     */
    public function balances(Project $project, ReportFilter $filter): Builder
    {
        $during = fn (string $column, ?string $kind = null): string => 'ROUND(SUM(CASE WHEN movements.occurred_on >= ?'
            .($kind === null ? '' : " AND movements.kind = '{$kind}'")." THEN movements.{$column} ELSE 0 END), 2)";

        return $this->movements($project, $filter)
            ->join('positions', 'positions.id', '=', 'workers.position_id')
            ->groupBy('workers.id', 'workers.name', 'workers.code', 'positions.name')
            ->select('workers.id as worker_id', 'workers.name as worker_name', 'workers.code as worker_code', 'positions.name as position_name')
            ->selectRaw('ROUND(SUM(CASE WHEN movements.occurred_on < ? THEN movements.given - movements.repaid ELSE 0 END), 2) as owed_before', [$filter->from])
            ->selectRaw($during('given').' as given', [$filter->from])
            ->selectRaw($during('repaid', self::DEDUCTED).' as deducted', [$filter->from])
            ->selectRaw($during('repaid', self::RETURNED).' as returned', [$filter->from])
            ->selectRaw('ROUND(SUM(movements.given - movements.repaid), 2) as owed_after')
            ->havingRaw('SUM(CASE WHEN movements.occurred_on >= ? THEN 1 ELSE 0 END) > 0 OR ROUND(SUM(movements.given - movements.repaid), 2) <> 0', [$filter->from])
            ->orderBy('workers.name')
            ->orderBy('workers.id');
    }

    /**
     * Everything until the last day of the period.
     */
    private function movements(Project $project, ReportFilter $filter): Builder
    {
        $advances = DB::table('cash_advances')
            ->where('cash_advances.project_id', $project->id)
            ->where('cash_advances.status', CashAdvanceStatus::Paid->value);
        $paid = $advances->clone()
            ->where('cash_advances.paid_on', '<=', $filter->until)
            ->select('cash_advances.worker_id', 'cash_advances.id as advance_id', 'cash_advances.number', 'cash_advances.paid_on as occurred_on')
            ->selectRaw("'".self::PAID."' as kind, cash_advances.purpose as note, cash_advances.amount as given, 0 as repaid");
        $repaid = $advances->clone()
            ->join('cash_advance_repayments', 'cash_advance_repayments.cash_advance_id', '=', 'cash_advances.id')
            ->leftJoin('payslips', 'payslips.id', '=', 'cash_advance_repayments.payslip_id')
            ->leftJoin('payroll_periods', 'payroll_periods.id', '=', 'payslips.payroll_period_id')
            ->whereNull('cash_advance_repayments.cancelled_at')
            ->where('cash_advance_repayments.repaid_on', '<=', $filter->until)
            ->select('cash_advances.worker_id', 'cash_advances.id as advance_id', 'cash_advances.number', 'cash_advance_repayments.repaid_on as occurred_on')
            ->selectRaw("CASE WHEN cash_advance_repayments.payslip_id IS NULL THEN '".self::RETURNED."' ELSE '".self::DEDUCTED."' END as kind")
            ->selectRaw('CASE WHEN cash_advance_repayments.payslip_id IS NULL THEN cash_advance_repayments.note WHEN payroll_periods.project_id = ? THEN payroll_periods.number END as note', [$project->id])
            ->selectRaw('0 as given, cash_advance_repayments.amount as repaid');

        return $filter->matching(DB::query()->fromSub($paid->unionAll($repaid), 'movements'), 'workers.name', 'workers.code')
            ->join('workers', 'workers.id', '=', 'movements.worker_id');
    }
}
