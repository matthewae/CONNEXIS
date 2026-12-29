<?php

namespace App\Core\Projects;

use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectFolder;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * One line of a project list: a folder with the projects that the reader may open, or a single project
 * without a folder.
 */
final readonly class ProjectGroup
{
    /**
     * @param  Collection<int, Project>  $projects  never empty, except for a folder without projects
     */
    public function __construct(
        public ?ProjectFolder $folder,
        public Collection $projects,
    ) {}

    /**
     * Groups appear in the order of their first project.
     *
     * @param  Collection<int, Project>  $projects  with their folder loaded
     * @return Collection<int, self>
     */
    public static function from(Collection $projects): Collection
    {
        return $projects
            ->groupBy(fn (Project $project): string => $project->project_folder_id === null ? "project-{$project->id}" : "folder-{$project->project_folder_id}")
            ->map(fn (Collection $group): self => new self($group->firstOrFail()->folder, $group->values()))
            ->values()
            ->toBase();
    }

    /**
     * Owners of the projects, usually one.
     */
    public function clients(): string
    {
        return $this->projects->pluck('client.name')->unique()->join(', ');
    }

    public function startsOn(): CarbonInterface
    {
        return $this->projects->min('starts_on');
    }

    /**
     * Null as long as one of the projects has no end yet.
     */
    public function endsOn(): ?CarbonInterface
    {
        return $this->projects->contains(fn (Project $project): bool => $project->ends_on === null) ? null : $this->projects->max('ends_on');
    }

    /**
     * @return Collection<string, int> number of projects by status
     */
    public function statuses(): Collection
    {
        return $this->projects->countBy(fn (Project $project): string => $project->status->value);
    }
}
