<?php

namespace App\Core\Access\Actions;

use App\Core\Access\AccountSafeguards;
use App\Models\User;

final class SetUserActivation
{
    public function __construct(private readonly AccountSafeguards $safeguards) {}

    public function handle(User $actor, User $user, bool $active): void
    {
        $this->safeguards->ensureNotSelf($actor, $user, 'Anda tidak bisa menonaktifkan akun Anda sendiri.');
        $this->safeguards->ensureCanManage($actor, $user);

        $user->forceFill(['is_active' => $active])->save();
    }
}
