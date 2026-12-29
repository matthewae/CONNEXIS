<?php

namespace App\Core\Access;

use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds the people to notify. Super administrators are left out: they may do everything, but the
 * daily work of a project is not theirs.
 */
final class PermissionHolders
{
    /**
     * Active users who hold a permission for the company, or in this project.
     *
     * @return Collection<int, User>
     */
    public function of(string $permission, ?Project $project): Collection
    {
        $grants = fn (Builder $query) => $query->where('name', $permission);

        return User::query()
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query
                ->whereHas('roles.permissions', $grants)
                ->when($project, fn (Builder $query) => $query->orWhereHas('projectMemberships', fn (Builder $query) => $query
                    ->where('project_id', $project?->id)
                    ->whereHas('role.permissions', $grants))))
            ->get();
    }
}
