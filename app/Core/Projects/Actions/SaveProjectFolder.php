<?php

namespace App\Core\Projects\Actions;

use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectFolder;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Names a folder and decides which projects are in it.
 */
final class SaveProjectFolder
{
    /**
     * @param  ?list<int>  $projectIds  everything in the folder afterwards, or null to leave that as it is
     */
    public function handle(User $actor, ?ProjectFolder $folder, string $name, ?array $projectIds = null): ProjectFolder
    {
        if ($actor->cannot('projects.manage')) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($folder, $name, $projectIds): ProjectFolder {
            $folder ??= new ProjectFolder;
            $folder->fill(['name' => $name])->save();

            if ($projectIds !== null) {
                $this->fill($folder, $projectIds);
            }

            return $folder;
        });
    }

    /**
     * One by one, so that the history of every project tells about it.
     *
     * @param  list<int>  $projectIds
     */
    private function fill(ProjectFolder $folder, array $projectIds): void
    {
        $folder->projects()->whereKeyNot($projectIds)->get()->each(fn (Project $project) => $project->update(['project_folder_id' => null]));
        Project::query()->whereKey($projectIds)->get()->each(fn (Project $project) => $project->update(['project_folder_id' => $folder->id]));
    }
}
