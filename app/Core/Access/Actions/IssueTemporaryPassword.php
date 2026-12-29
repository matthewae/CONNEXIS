<?php

namespace App\Core\Access\Actions;

use App\Core\Access\AccountSafeguards;
use App\Core\Access\TemporaryPassword;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Replaces a forgotten password for an employee who cannot receive the reset email.
 */
final class IssueTemporaryPassword
{
    public function __construct(private readonly AccountSafeguards $safeguards) {}

    public function handle(User $actor, User $user): string
    {
        $this->safeguards->ensureNotSelf($actor, $user, 'Ganti kata sandi Anda sendiri lewat menu Akun saya.');
        $this->safeguards->ensureCanManage($actor, $user);

        $password = TemporaryPassword::generate();

        DB::transaction(function () use ($user, $password): void {
            $user->forceFill([
                'password' => $password,
                'must_change_password' => true,
                'remember_token' => Str::random(60),
            ])->save();
            $user->recordAudit('temporary_password_issued');
        });

        return $password;
    }
}
