<?php

namespace App\Core\Access\Actions;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Access\PermissionCatalog;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds roles and permissions that a new version introduces.
 *
 * Existing records stay as they are, so changes made by an administrator are never overwritten.
 */
final class SynchronizeAccess
{
    public function __construct(
        private readonly PermissionCatalog $catalog,
        private readonly PermissionRegistrar $registrar,
    ) {}

    public function handle(): void
    {
        DB::transaction(function (): void {
            $roles = Role::withoutEvents($this->ensureRoles(...));
            $existing = Permission::query()->pluck('id', 'name');

            foreach ($this->catalog->defaultGrants() as $name => $defaultRoles) {
                if ($existing->has($name)) {
                    continue;
                }

                $permission = Permission::query()->create(['name' => $name, 'guard_name' => 'web']);

                foreach ($defaultRoles as $role) {
                    $roles[$role->value]->permissions()->syncWithoutDetaching([$permission->getKey()]);
                }
            }

            $roles[DefaultRole::SuperAdministrator->value]->permissions()->sync(Permission::query()->pluck('id'));
        });

        $this->registrar->forgetCachedPermissions();
    }

    /**
     * @return array<string, Role>
     */
    private function ensureRoles(): array
    {
        $roles = [];

        foreach (DefaultRole::cases() as $role) {
            $roles[$role->value] = Role::query()->firstOrCreate(
                ['name' => $role->value, 'guard_name' => 'web'],
                [
                    'label' => $role->label(),
                    'description' => $role->description(),
                    'is_company_only' => $role->isCompanyOnly(),
                    'is_system' => true,
                ],
            );
        }

        return $roles;
    }
}
