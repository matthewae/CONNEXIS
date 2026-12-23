<?php

namespace App\Core\Access;

use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Decides what a user may do.
 *
 * A company role covers every project. A project role covers only the project it was assigned in.
 */
final class AccessControl
{
    /** @var array<int, Collection<int, ProjectMember>> */
    private array $memberships = [];

    public function allows(User $user, string $permission, ?Project $project = null): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->checkPermissionTo($permission)) {
            return true;
        }

        return $project !== null && $this->membershipsOf($user)
            ->where('project_id', $project->id)
            ->contains(fn (ProjectMember $member): bool => $member->role->checkPermissionTo($permission));
    }

    /**
     * @return Builder<Project>
     */
    public function visibleProjects(User $user): Builder
    {
        if ($this->allows($user, 'projects.view')) {
            return Project::query();
        }

        $projectIds = ! $user->is_active ? [] : $this->membershipsOf($user)
            ->filter(fn (ProjectMember $member): bool => $member->role->checkPermissionTo('projects.view'))
            ->pluck('project_id')
            ->unique()
            ->all();

        return Project::query()->whereKey($projectIds);
    }

    /**
     * Forget memberships already read in this request, because one of them changed.
     */
    public function forgetMemberships(): void
    {
        $this->memberships = [];
    }

    /**
     * @return Collection<int, ProjectMember>
     */
    private function membershipsOf(User $user): Collection
    {
        return $this->memberships[$user->id] ??= ProjectMember::query()
            ->whereBelongsTo($user)
            ->with('role.permissions')
            ->get();
    }
}
