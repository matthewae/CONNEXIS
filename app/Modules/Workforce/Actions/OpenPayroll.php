<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\PayrollStatus;
use App\Modules\Workforce\WageHistory;
use App\Modules\Workforce\WorkDate;
use App\Modules\Workforce\WorkerAccess;
use App\Modules\Workforce\WorkWeek;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Starts the payroll of one week. Nothing is stored yet about wages, so that they follow the attendance
 * until the period is submitted.
 */
final class OpenPayroll
{
    private const NUMBER_CODE = 'UPH';

    public function __construct(
        private readonly WorkerAccess $access,
        private readonly DocumentNumberer $numberer,
        private readonly Settings $settings,
        private readonly WageHistory $history,
    ) {}

    /**
     * @param  Carbon  $date  any day of the week
     */
    public function handle(User $actor, Project $project, Carbon $date): PayrollPeriod
    {
        $this->access->ensureIn($actor, WorkerAccess::SET_WAGES, $project);
        $from = WorkWeek::firstDay($date, (int) $this->settings->get('workforce.payroll.week_start', $project, $date));

        if ($from->isAfter(today())) {
            throw new BusinessRuleViolation('Minggu ini belum mulai.');
        }

        return DB::transaction(function () use ($actor, $project, $from): PayrollPeriod {
            // Two people who open the same week wait for each other here.
            Project::query()->whereKey($project->id)->lockForUpdate()->pluck('id');
            [$from, $until] = $this->uncovered($project, $from, $from->copy()->addDays(6));

            $period = PayrollPeriod::query()->create([
                'number' => $this->numberer->next(self::NUMBER_CODE, $project, $until),
                'project_id' => $project->id,
                'starts_on' => $from,
                'ends_on' => $until,
                'pay_on' => WorkDate::next($until, (int) $this->settings->get('workforce.payroll.payday', $project, $until)),
                'status' => PayrollStatus::Draft,
                'created_by' => $actor->id,
            ])->setRelation('project', $project);
            $this->history->record($period, 'created', after: ['starts_on' => $from, 'ends_on' => $until]);

            return $period;
        }, attempts: 3);
    }

    /**
     * Periods never overlap. When the first day of the week changed in the settings, the first new
     * period is shorter.
     *
     * @return array{Carbon, Carbon}
     */
    private function uncovered(Project $project, Carbon $from, Carbon $until): array
    {
        $covering = PayrollPeriod::query()
            ->whereBelongsTo($project)
            ->whereNot('status', PayrollStatus::Cancelled)
            ->where('starts_on', '<=', $until)
            ->where('ends_on', '>=', $from)
            ->orderBy('starts_on')
            ->get();

        foreach ($covering as $period) {
            if ($period->starts_on->lte($from)) {
                $from = $period->ends_on->copy()->addDay();
            } else {
                $until = $period->starts_on->copy()->subDay();

                break;
            }
        }

        if ($from->isAfter($until)) {
            throw new BusinessRuleViolation("Upah minggu ini sudah dibuat dengan nomor {$covering->firstOrFail()->number}.");
        }

        return [$from, $until];
    }
}
