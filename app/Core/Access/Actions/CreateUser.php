<?php

namespace App\Core\Access\Actions;

use App\Core\Access\AccountSafeguards;
use App\Core\Access\CreatedAccount;
use App\Core\Access\TemporaryPassword;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreateUser
{
    public function __construct(private readonly AccountSafeguards $safeguards) {}

    /**
     * @param  array{name: string, email: string, phone: ?string}  $data
     * @param  list<int>  $roleIds
     */
    public function handle(User $actor, array $data, array $roleIds): CreatedAccount
    {
        $this->safeguards->ensureCanAssign($actor, $roleIds);

        $password = TemporaryPassword::generate();

        $user = DB::transaction(function () use ($data, $roleIds, $password): User {
            $user = new User($data);
            $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
            $user->syncRoles($roleIds);

            if ($roleIds !== []) {
                $user->recordAudit('roles_changed', after: ['roles' => $user->roles()->pluck('label')->all()]);
            }

            return $user;
        });

        return new CreatedAccount($user, $password);
    }
}
