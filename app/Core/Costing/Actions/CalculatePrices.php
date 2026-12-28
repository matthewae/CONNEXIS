<?php

namespace App\Core\Costing\Actions;

use App\Core\Access\AccessControl;
use App\Core\Audit\AuditTrail;
use App\Core\Costing\ChargeWriter;
use App\Core\Costing\Models\ChargeCalculation;
use App\Core\Costing\Models\ChargeEntry;
use App\Core\Costing\Models\CostEntry;
use App\Core\Costing\UnpricedCosts;
use App\Core\ModuleRegistry\ModuleRegistry;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Calculates client prices after a margin was set or corrected. Prices otherwise never change by
 * themselves, and a PDF that was issued before keeps the prices printed in it.
 */
final class CalculatePrices
{
    /** Keeps one run well within the time that shared hosting allows. */
    private const LIMIT = 3000;

    public function __construct(
        private readonly AccessControl $access,
        private readonly UnpricedCosts $unpriced,
        private readonly ChargeWriter $charges,
        private readonly AuditTrail $audit,
        private readonly ModuleRegistry $modules,
    ) {}

    /**
     * Price what has no price yet.
     *
     * @param  list<string>  $modules
     * @return int number of costs that received a price
     */
    public function missing(User $actor, Project $project, array $modules, ReportFilter $filter): int
    {
        return $this->run($actor, $project, $modules, $filter, fn (string $module): Collection => $this->unpriced->query($project, [$module], $filter)->oldest('id')->get());
    }

    /**
     * Calculate every price again with the margins as they are now. The old prices stay in the history.
     * What was returned or cancelled later follows, also when that happened after the period.
     *
     * @param  list<string>  $modules
     * @return int number of costs that received a price
     */
    public function again(User $actor, Project $project, array $modules, ReportFilter $filter): int
    {
        return $this->run($actor, $project, $modules, $filter, function (string $module) use ($project, $filter): Collection {
            $costs = $filter->narrow(CostEntry::query(), 'cost_entries')
                ->where('project_id', $project->id)
                ->where('module', $module)
                ->where('is_chargeable', true)
                ->whereNull('reverses_id')
                ->get();
            $latest = $costs;

            while ($latest->isNotEmpty()) {
                $latest = CostEntry::query()->whereIn('reverses_id', $latest->modelKeys())->get();
                $costs = $costs->concat($latest);
            }

            ChargeEntry::query()
                ->current()
                ->whereIn('id', ChargeCalculation::query()->select('charge_entry_id')->whereIn('cost_entry_id', $costs->modelKeys()))
                ->update(['replaced_at' => now()]);

            return $costs->sortBy('id')->values();
        });
    }

    /**
     * @param  list<string>  $modules
     * @param  Closure(string): Collection<int, CostEntry>  $select
     */
    private function run(User $actor, Project $project, array $modules, ReportFilter $filter, Closure $select): int
    {
        if (! $this->access->allows($actor, 'client-prices.manage', $project)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($actor, $project, $modules, $filter, $select): int {
            // Two people who press the button at the same time must not price a cost twice.
            Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $found = 0;
            $priced = 0;

            foreach ($modules as $module) {
                $before = $this->total($project, $module, $filter);
                $costs = $select($module);
                $found += $costs->count();

                if ($found > self::LIMIT) {
                    throw new BusinessRuleViolation('Terlalu banyak catatan untuk dihitung sekaligus. Perpendek periodenya.');
                }

                foreach ($costs as $cost) {
                    $priced += $this->charges->price($actor, $cost->setRelation('project', $project)) === null ? 0 : 1;
                }

                if ($costs->isNotEmpty()) {
                    $this->audit->record(
                        'calculated', 'client_price', null, "{$this->modules->get($module)->name()}, {$filter->period()}",
                        before: ['charge_total' => $before],
                        after: ['charge_total' => $this->total($project, $module, $filter)],
                        projectId: $project->id,
                        visibleWith: 'client-prices.view',
                    );
                }
            }

            return $priced;
        });
    }

    private function total(Project $project, string $module, ReportFilter $filter): string
    {
        $total = $filter->narrow(ChargeEntry::query(), 'charge_entries')
            ->current()
            ->where('project_id', $project->id)
            ->where('module', $module)
            ->sum('total_price');

        return (string) BigDecimal::of((string) $total)->toScale(2, RoundingMode::HalfUp);
    }
}
