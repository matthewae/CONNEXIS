<?php

namespace App\Core\Access;

use App\Core\Access\Models\Role;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;

/**
 * Rules that keep an administrator from taking over a higher account or locking everyone out.
 *
 * They are fixed in code on purpose, because a setting that weakens them would defeat them.
 */
final class AccountSafeguards
{
    public function ensureCanManage(User $actor, User $target): void
    {
        if ($target->isSuperAdministrator() && ! $actor->isSuperAdministrator()) {
            throw new BusinessRuleViolation('Akun Super Administrator hanya bisa diubah oleh Super Administrator lain.');
        }
    }

    public function ensureNotSelf(User $actor, User $target, string $message): void
    {
        if ($actor->is($target)) {
            throw new BusinessRuleViolation($message);
        }
    }

    /**
     * @param  list<int>  $roleIds
     */
    public function ensureCanAssign(User $actor, array $roleIds): void
    {
        if ($actor->isSuperAdministrator()) {
            return;
        }

        if (Role::query()->whereKey($roleIds)->where('name', DefaultRole::SuperAdministrator->value)->exists()) {
            throw new BusinessRuleViolation('Peran Super Administrator hanya bisa diberikan oleh Super Administrator lain.');
        }
    }
}
