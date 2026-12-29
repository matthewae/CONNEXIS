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
    /** @var array<int, Collection<int, Collection<int, ProjectMember>>> by user, then by project */
    private array $memberships = [];

    public function allows(User $user, string $permission, ?Project $project = null): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->checkPermissionTo($permission)) {
            return true;
        }

        return $project !== null && $this->holds($this->membershipsOf($user)->get($project->id), $permission);
    }

    /**
     * Whether the user holds a permission for the company or in at least one project. Use this only
     * to read data that all projects share, such as the item catalog.
     */
    public function allowsAnywhere(User $user, string $permission): bool
    {
        return $this->allows($user, $permission) || ($user->is_active && $this->membershipsOf($user)
            ->contains(fn (Collection $members): bool => $this->holds($members, $permission)));
    }

    /**
     * @return Builder<Project>
     */
    public function visibleProjects(User $user): Builder
    {
        return $this->projectsAllowing($user, 'projects.view');
    }

    /**
     * Projects in which the user holds a permission.
     *
     * @return Builder<Project>
     */
    public function projectsAllowing(User $user, string $permission): Builder
    {
        if ($this->allows($user, $permission)) {
            return Project::query();
        }

        $projectIds = ! $user->is_active ? [] : $this->membershipsOf($user)
            ->filter(fn (Collection $members): bool => $this->holds($members, $permission))
            ->keys()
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
     * @param  Collection<int, ProjectMember>|null  $members
     */
    private function holds(?Collection $members, string $permission): bool
    {
        return $members !== null && $members->contains(fn (ProjectMember $member): bool => $member->role->checkPermissionTo($permission));
    }

    /**
     * @return Collection<int, Collection<int, ProjectMember>> by project
     */
    private function membershipsOf(User $user): Collection
    {
        return $this->memberships[$user->id] ??= ProjectMember::query()
            ->whereBelongsTo($user)
            ->with('role.permissions')
            ->get()
            ->toBase()
            ->groupBy('project_id');
    }
}
