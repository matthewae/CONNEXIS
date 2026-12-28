<?php

namespace App\Modules\Workforce\Queries;

use App\Core\Projects\Models\Project;
use App\Core\Settings\Settings;
use App\Modules\Workforce\Models\Holiday;
use App\Modules\Workforce\WageBasis;
use App\Modules\Workforce\WageRules;
use Illuminate\Support\Carbon;

/**
 * The rules, the daily rates, and the days off behind the wages of a week. Payslips and reports both
 * read them here, so that they arrive at the same amounts.
 *
 * Check the wage permission before showing the result.
 */
final class WageBases
{
    public function __construct(
        private readonly Settings $settings,
        private readonly WorkerRates $rates,
    ) {}

    /**
     * The rules of a week are those of its last day.
     */
    public function rules(Project $project, Carbon $lastDay): WageRules
    {
        return WageRules::on($this->settings, $project, $lastDay);
    }

    /**
     * @param  array<int, Carbon>  $dates  on which people worked
     * @param  list<int>  $workerIds
     */
    public function of(Project $project, Carbon $lastDay, array $dates, array $workerIds): WageBasis
    {
        $rules = $this->rules($project, $lastDay);
        $rates = [];

        foreach ($dates as $date) {
            $rates[$date->toDateString()] ??= $this->rates->on($date, $workerIds, $project);
        }

        return new WageBasis($rules, $rates, $this->daysOff($rules, $dates));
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
}
