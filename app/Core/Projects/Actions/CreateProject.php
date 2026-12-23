<?php

namespace App\Core\Projects\Actions;

use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class CreateProject
{
    public function __construct(private readonly ModuleActivation $modules) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, array $data): Project
    {
        if ($actor->cannot('projects.manage')) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($actor, $data): Project {
            $project = new Project($data);
            $project->forceFill(['created_by' => $actor->id])->save();

            $this->modules->activateDefaults($project);

            return $project;
        });
    }
}
