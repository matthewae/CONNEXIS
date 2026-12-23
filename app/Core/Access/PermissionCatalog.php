<?php

namespace App\Core\Access;

use App\Core\ModuleRegistry\ModuleRegistry;

/**
 * Every permission the application knows: those of Core plus those declared by installed modules.
 */
final class PermissionCatalog
{
    /** @var array<string, list<DefaultRole>>|null */
    private ?array $grants = null;

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * @return list<PermissionGroup>
     */
    private function coreGroups(): array
    {
        return [
            new PermissionGroup('projects', 'Proyek dan anggotanya',
                view: DefaultRole::cases(),
                manage: [DefaultRole::CompanyAdministrator, DefaultRole::ProjectManager],
            ),
            new PermissionGroup('clients', 'Pemberi kerja',
                view: [DefaultRole::CompanyAdministrator, DefaultRole::ProjectManager, DefaultRole::FinanceOfficer],
                manage: [DefaultRole::CompanyAdministrator],
            ),
            new PermissionGroup('users', 'Pengguna',
                view: [DefaultRole::CompanyAdministrator],
                manage: [DefaultRole::CompanyAdministrator],
            ),
            new PermissionGroup('roles', 'Peran dan izin',
                view: [DefaultRole::CompanyAdministrator],
            ),
            new PermissionGroup('modules', 'Modul perusahaan',
                manage: [DefaultRole::CompanyAdministrator],
            ),
        ];
    }

    /**
     * Permission names with the roles that receive them by default.
     *
     * @return array<string, list<DefaultRole>>
     */
    public function defaultGrants(): array
    {
        return $this->grants ??= array_merge(...array_map(
            fn (PermissionGroup $group): array => $group->defaultGrants(),
            $this->groups(),
        ));
    }

    /**
     * @return list<PermissionGroup>
     */
    public function groups(): array
    {
        return [...$this->coreGroups(), ...$this->moduleGroups()];
    }

    /**
     * Keep registered permissions only, and add the view permission wherever another one is held.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public function normalize(array $permissions): array
    {
        $normalized = [];

        foreach ($this->groups() as $group) {
            $held = array_values(array_intersect(array_keys($group->defaultGrants()), $permissions));

            if ($held !== [] && $group->has(Ability::View)) {
                $held[] = $group->permission(Ability::View);
            }

            array_push($normalized, ...$held);
        }

        return array_values(array_unique($normalized));
    }

    public function has(string $permission): bool
    {
        return array_key_exists($permission, $this->defaultGrants());
    }

    /**
     * @return list<PermissionGroup>
     */
    private function moduleGroups(): array
    {
        $groups = [];

        foreach ($this->modules->all() as $module) {
            array_push($groups, ...$module->permissionGroups());
        }

        return $groups;
    }
}
