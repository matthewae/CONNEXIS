<?php

namespace App\Core\Projects\Actions;

use App\Core\Projects\Models\ProjectMember;
use App\Core\Projects\ProjectAuthority;
use App\Models\User;

final class RemoveProjectMember
{
    public function __construct(private readonly ProjectAuthority $authority) {}

    public function handle(User $actor, ProjectMember $member): void
    {
        $this->authority->ensureCanChangeMembership($actor, $member->project, $member->user);

        $member->delete();
    }
}
