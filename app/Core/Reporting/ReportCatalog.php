<?php

namespace App\Core\Reporting;

use App\Core\Costing\ProjectCostReport;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\Models\Project;
use App\Models\User;

/**
 * Reports about a whole project, and those of the modules that it uses.
 */
final class ReportCatalog
{
    /** @var list<class-string<Report>> */
    private const PROJECT_REPORTS = [ProjectCostReport::class];

    public function __construct(private readonly ModuleActivation $modules) {}

    /**
     * Reports of which the user may print at least one version.
     *
     * @return array<string, Report>
     */
    public function for(User $user, Project $project): array
    {
        $reports = [];

        foreach ($this->classes($project) as $class) {
            $report = app($class);

            if (array_any(ReportVersion::cases(), fn (ReportVersion $version): bool => $report->isAllowed($user, $project, $version))) {
                $reports[$report->key()] = $report;
            }
        }

        return $reports;
    }

    /**
     * The report for one version, or null when the user may not print it.
     */
    public function find(User $user, Project $project, string $key, ReportVersion $version): ?Report
    {
        $report = $this->for($user, $project)[$key] ?? null;

        return $report?->isAllowed($user, $project, $version) ? $report : null;
    }

    /**
     * @return list<class-string<Report>>
     */
    private function classes(Project $project): array
    {
        $classes = self::PROJECT_REPORTS;

        foreach ($this->modules->activeModules($project) as $module) {
            $classes = [...$classes, ...$module->reports()];
        }

        return $classes;
    }
}
