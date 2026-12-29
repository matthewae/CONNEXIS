<?php

namespace App\Core\Projects\Actions;

use App\Core\Access\Models\Role;
use App\Core\Notifications\UserNotice;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectMember;
use App\Core\Projects\ProjectAuthority;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;

final class AssignProjectMember
{
    public function __construct(private readonly ProjectAuthority $authority) {}

    public function handle(User $actor, Project $project, User $user, Role $role): ProjectMember
    {
        $this->authority->ensureCanChangeMembership($actor, $project, $user);

        if (! $user->is_active) {
            throw new BusinessRuleViolation('Akun ini dinonaktifkan. Aktifkan dulu sebelum menugaskannya ke proyek.');
        }

        if ($role->is_company_only) {
            throw new BusinessRuleViolation("Peran {$role->label} berlaku untuk seluruh perusahaan, bukan untuk satu proyek.");
        }

        $member = ProjectMember::query()->createOrFirst([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
        ]);

        if (! $member->wasRecentlyCreated) {
            throw new BusinessRuleViolation("{$user->name} sudah menjadi {$role->label} di proyek ini.");
        }

        if (! $user->is($actor)) {
            $user->notify(new UserNotice(
                "Anda ditugaskan ke {$project->name}",
                "Peran Anda di proyek ini: {$role->label}.",
                route('projects.show', $project, absolute: false),
            ));
        }

        return $member;
    }
}
