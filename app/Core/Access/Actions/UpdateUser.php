<?php

namespace App\Core\Access\Actions;

use App\Core\Access\AccountSafeguards;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdateUser
{
    public function __construct(private readonly AccountSafeguards $safeguards) {}

    /**
     * @param  array{name: string, email: string, phone: ?string}  $data
     * @param  list<int>  $roleIds
     */
    public function handle(User $actor, User $user, array $data, array $roleIds): void
    {
        $this->safeguards->ensureCanManage($actor, $user);

        $current = $user->roles()->pluck('id')->sort()->values()->all();
        $wanted = collect($roleIds)->unique()->sort()->values()->all();

        if ($current !== $wanted) {
            $this->safeguards->ensureNotSelf($actor, $user, 'Anda tidak bisa mengubah peran Anda sendiri.');
            $this->safeguards->ensureCanAssign($actor, $wanted);
        }

        DB::transaction(function () use ($user, $data, $wanted): void {
            $user->update($data);
            $user->syncRoles($wanted);
        });
    }
}
