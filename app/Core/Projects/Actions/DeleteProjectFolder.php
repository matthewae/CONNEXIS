<?php

namespace App\Core\Projects\Actions;

use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectFolder;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Removes a folder. Its projects stay and stand on their own again.
 */
final class DeleteProjectFolder
{
    public function handle(User $actor, ProjectFolder $folder): void
    {
        if ($actor->cannot('projects.manage')) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($folder): void {
            $folder->projects()->get()->each(fn (Project $project) => $project->update(['project_folder_id' => null]));
            $folder->delete();
        });
    }
}
