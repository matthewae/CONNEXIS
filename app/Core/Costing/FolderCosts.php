<?php

namespace App\Core\Costing;

use App\Core\Access\AccessControl;
use App\Core\Costing\Models\CostEntry;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectFolder;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportSheet;
use App\Core\Reporting\ReportVersion;
use App\Core\Reporting\SheetColumn;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * The costs of all projects in one folder side by side. It exists for the company only: a client receives
 * a PDF per project, because the number, the archive, and the contract belong to one project.
 */
final class FolderCosts
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly ProjectCostReport $report,
        private readonly ProjectCosts $costs,
        private readonly CostSources $sources,
    ) {}

    public function isReadable(User $reader, Project $project): bool
    {
        return $this->access->allows($reader, 'projects.view', $project) && $this->report->isAllowed($reader, $project, ReportVersion::Internal);
    }

    /**
     * Projects in the folder whose costs the reader may see.
     *
     * @return Collection<int, Project>
     */
    public function projects(User $reader, ProjectFolder $folder): Collection
    {
        return $folder->projects()->with('client')->orderBy('name')->orderBy('id')->get()
            ->filter(fn (Project $project): bool => $this->isReadable($reader, $project))
            ->values();
    }

    /**
     * Whether the reader sees a folder only as far as somebody assigned them to its projects. The recap
     * says so, without telling how many other projects there are.
     */
    public function isLimited(User $reader): bool
    {
        return ! $this->access->allows($reader, ProjectCostReport::PERMISSION);
    }

    /**
     * From the first cost until today, so that a recap opens with everything spent so far.
     *
     * @param  Collection<int, Project>  $projects
     */
    public function wholePeriod(Collection $projects): ReportFilter
    {
        $first = CostEntry::query()->whereIn('project_id', $projects->modelKeys())->min('occurred_on');
        $today = CarbonImmutable::today();

        return new ReportFilter($first === null ? $today->startOfMonth() : CarbonImmutable::parse($first)->startOfDay()->min($today), $today);
    }

    /**
     * @param  Collection<int, Project>  $projects
     */
    public function recap(Collection $projects, ReportFilter $filter): FolderRecap
    {
        $rows = $this->costs->totals($projects->modelKeys(), $filter)->get();
        $keys = array_values(array_intersect($this->sources->keys(), $rows->pluck('module')->all()));

        return new FolderRecap(
            array_combine($keys, array_map(fn (string $module): string => $this->sources->nameOf($module), $keys)),
            array_values($projects->map(fn (Project $project): FolderRecapLine => new FolderRecapLine(
                $project,
                array_map(fn (string $module): CostTotals => CostTotals::of($rows->where('project_id', $project->id)->where('module', $module)), array_combine($keys, $keys)),
                CostTotals::of($rows->where('project_id', $project->id)),
                $this->sources->gaps($project, $filter),
            ))->all()),
            array_map(fn (string $module): CostTotals => CostTotals::of($rows->where('module', $module)), array_combine($keys, $keys)),
            CostTotals::of($rows),
            $this->sources->timingsOf($keys),
        );
    }

    /**
     * @param  Collection<int, Project>  $projects
     */
    public function countEntries(Collection $projects, ReportFilter $filter): int
    {
        return $this->costs->entries($projects->modelKeys(), $filter)->count();
    }

    /**
     * @param  Collection<int, Project>  $projects
     */
    public function sheet(Collection $projects, ReportFilter $filter): ReportSheet
    {
        return new ReportSheet([
            SheetColumn::text('Proyek', 'project_name', 34),
            SheetColumn::text('Kode proyek', 'project_code', 14),
            ...$this->report->columns(),
        ], $this->report->entries($projects->modelKeys(), $filter));
    }
}
