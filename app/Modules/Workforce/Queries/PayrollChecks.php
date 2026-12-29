<?php

namespace App\Modules\Workforce\Queries;

use App\Core\Approval\ApprovalStatus;
use App\Modules\Workforce\Models\Attendance;
use App\Modules\Workforce\Models\AttendanceCorrection;
use App\Modules\Workforce\Models\Holiday;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\OvertimeStatus;
use App\Modules\Workforce\WageRules;
use Illuminate\Support\Carbon;

/**
 * What is not finished in a period, and would be missing on the payslips. It does not stop the payroll,
 * because later records are paid with the next period.
 */
final class PayrollChecks
{
    /**
     * @return array{blank: int, blank_on: ?Carbon, corrections: int, overtime: int} the first blank day helps to find it
     */
    public function for(PayrollPeriod $period, WageRules $rules): array
    {
        [$blank, $blankOn] = $this->blankAttendance($period, $rules);

        return [
            'blank' => $blank,
            'blank_on' => $blankOn,
            'corrections' => AttendanceCorrection::query()
                ->where('project_id', $period->project_id)
                ->whereBetween('work_date', [$period->starts_on, $period->ends_on])
                ->where('status', ApprovalStatus::Pending)
                ->count(),
            'overtime' => OvertimeAssignment::query()
                ->where('project_id', $period->project_id)
                ->whereBetween('work_date', [$period->starts_on, $period->ends_on])
                ->whereIn('status', [OvertimeStatus::Draft, OvertimeStatus::Pending, OvertimeStatus::Rejected, OvertimeStatus::Approved])
                ->count(),
        ];
    }

    /**
     * @return array{int, ?Carbon}
     */
    private function blankAttendance(PayrollPeriod $period, WageRules $rules): array
    {
        $until = $period->ends_on->min(today());
        $crew = ProjectWorker::query()->where('project_id', $period->project_id)->during($period->starts_on, $until)->get();
        $holidays = Holiday::query()->whereBetween('holiday_on', [$period->starts_on, $until])->get()->map(fn (Holiday $holiday): string => $holiday->holiday_on->toDateString());
        $recorded = Attendance::query()
            ->where('project_id', $period->project_id)
            ->whereBetween('work_date', [$period->starts_on, $until])
            ->get(['worker_id', 'work_date'])
            ->mapWithKeys(fn (Attendance $attendance): array => ["{$attendance->worker_id}|{$attendance->work_date->toDateString()}" => true]);
        $blank = 0;
        $first = null;

        for ($date = $period->starts_on->copy(); $date->lte($until); $date->addDay()) {
            if ($rules->isRestDay($date) || $holidays->contains($date->toDateString())) {
                continue;
            }

            $missing = $crew->filter(fn (ProjectWorker $member): bool => $member->joined_on->lte($date)
                && ($member->left_on === null || $member->left_on->gte($date))
                && ! $recorded->has("{$member->worker_id}|{$date->toDateString()}"))->unique('worker_id')->count();
            $blank += $missing;
            $first ??= $missing > 0 ? $date->copy() : null;
        }

        return [$blank, $first];
    }
}
