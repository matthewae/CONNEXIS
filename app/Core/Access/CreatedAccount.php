<?php

namespace App\Core\Access;

use App\Models\User;

/**
 * The temporary password is available only here. It is stored hashed and cannot be shown again.
 */
final readonly class CreatedAccount
{
    public function __construct(
        public User $user,
        #[\SensitiveParameter] public string $temporaryPassword,
    ) {}
}
