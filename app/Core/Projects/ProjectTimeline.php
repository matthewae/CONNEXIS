<?php

namespace App\Core\Projects;

use App\Core\Projects\Models\Project;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Places project schedules on a shared month axis. Positions are percentages of the axis width.
 */
final readonly class ProjectTimeline
{
    private const LONGEST_VIEW_BACK = 12;

    private const LONGEST_VIEW_AHEAD = 18;

    /**
     * @param  list<array{project: Project, left: float, width: float, isOpenEnded: bool, isLate: bool}>  $bars
     * @param  list<array{label: string, left: float}>  $months
     */
    private function __construct(public array $bars, public array $months, public float $today) {}

    /**
     * @param  Collection<int, Project>  $projects
     */
    public static function for(Collection $projects, CarbonInterface $today): self
    {
        $start = $projects->min('starts_on')?->copy()->startOfMonth() ?? $today->copy()->startOfMonth();
        $start = $start->max($today->copy()->startOfMonth()->subMonths(self::LONGEST_VIEW_BACK))->min($today->copy()->startOfMonth());

        $end = ($projects->max('ends_on') ?? $today)->copy()->startOfMonth()->addMonth();
        $end = $end->max($today->copy()->startOfMonth()->addMonths(3))->min($today->copy()->startOfMonth()->addMonths(self::LONGEST_VIEW_AHEAD));

        $days = $start->diffInDays($end);
        $position = fn (CarbonInterface $date): float => round(min(100, max(0, $start->diffInDays($date) / $days * 100)), 3);

        $bars = [];

        foreach ($projects as $project) {
            $left = $position($project->starts_on);
            $right = $project->ends_on === null ? 100.0 : $position($project->ends_on->copy()->addDay());

            $bars[] = [
                'project' => $project,
                'left' => $left,
                'width' => max(1.0, round($right - $left, 3)),
                'isOpenEnded' => $project->ends_on === null,
                'isLate' => $project->ends_on !== null && $project->ends_on->lt($today),
            ];
        }

        return new self($bars, self::months($start, $end, $position), $position($today));
    }

    /**
     * @param  callable(CarbonInterface): float  $position
     * @return list<array{label: string, left: float}>
     */
    private static function months(CarbonInterface $start, CarbonInterface $end, callable $position): array
    {
        $months = [];

        for ($month = $start->copy(); $month->lt($end); $month = $month->copy()->addMonth()) {
            $months[] = [
                'label' => $month->translatedFormat($months === [] || $month->month === 1 ? 'M Y' : 'M'),
                'left' => $position($month),
            ];
        }

        return $months;
    }
}
