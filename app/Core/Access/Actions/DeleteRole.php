<?php

namespace App\Core\Access\Actions;

use App\Core\Access\Models\Role;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

final class DeleteRole
{
    public function handle(User $actor, Role $role): void
    {
        if (! $actor->isSuperAdministrator()) {
            throw new AuthorizationException;
        }

        if ($role->is_system) {
            throw new BusinessRuleViolation('Peran bawaan tidak bisa dihapus. Anda tetap bisa mengubah izinnya.');
        }

        if ($role->users()->exists() || $role->projectMembers()->exists()) {
            throw new BusinessRuleViolation('Peran ini masih dipakai. Pindahkan penggunanya ke peran lain dulu.');
        }

        $role->delete();
    }
}
