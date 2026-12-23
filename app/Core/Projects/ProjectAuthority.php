<?php

namespace App\Core\Projects;

use App\Core\Access\AccessControl;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

final class ProjectAuthority
{
    public function __construct(private readonly AccessControl $access) {}

    /**
     * Someone who manages a project only through a role in that project must not widen their own access there.
     */
    public function ensureCanChangeMembership(User $actor, Project $project, User $member): void
    {
        if (! $this->access->allows($actor, 'projects.manage', $project)) {
            throw new AuthorizationException;
        }

        if ($actor->is($member) && ! $this->access->allows($actor, 'projects.manage')) {
            throw new BusinessRuleViolation('Anda tidak bisa mengubah peran Anda sendiri di proyek ini. Minta bantuan administrator.');
        }
    }
}
