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
            new PermissionGroup('settings', 'Pengaturan perusahaan',
                manage: [DefaultRole::CompanyAdministrator],
            ),
            // A backup holds everything, so no role receives this until the super administrator decides.
            new PermissionGroup('system', 'Server dan cadangan seluruh data',
                manage: [],
            ),
            new PermissionGroup('audit', 'Riwayat perubahan',
                view: [DefaultRole::CompanyAdministrator, DefaultRole::ProjectManager],
            ),
            new PermissionGroup('documents', 'Dokumen proyek',
                view: DefaultRole::cases(),
                manage: DefaultRole::cases(),
                approve: [DefaultRole::ProjectManager],
            ),
            new PermissionGroup('personal-data', 'Data pribadi pekerja',
                view: [DefaultRole::CompanyAdministrator, DefaultRole::WorkforceAdministrator],
            ),
            new PermissionGroup('catalog', 'Katalog barang dan vendor',
                view: DefaultRole::cases(),
                manage: [DefaultRole::CompanyAdministrator, DefaultRole::ProcurementOfficer],
            ),
            new PermissionGroup('internal-prices', 'Harga internal',
                view: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::FinanceOfficer,
                    DefaultRole::ProcurementOfficer,
                ],
                manage: [DefaultRole::CompanyAdministrator, DefaultRole::FinanceOfficer],
            ),
            new PermissionGroup('client-prices', 'Harga klien dan margin',
                view: [DefaultRole::CompanyAdministrator, DefaultRole::ProjectManager, DefaultRole::FinanceOfficer],
                manage: [DefaultRole::CompanyAdministrator, DefaultRole::FinanceOfficer],
            ),
            // It adds up wages per position too, which not everyone who sees purchase prices may know.
            new PermissionGroup('project-costs', 'Rekap biaya proyek, termasuk jumlah upah',
                view: [DefaultRole::CompanyAdministrator, DefaultRole::ProjectManager, DefaultRole::FinanceOfficer],
            ),
            new PermissionGroup('client-reports', 'PDF versi eksternal untuk klien',
                export: [DefaultRole::CompanyAdministrator, DefaultRole::ProjectManager, DefaultRole::FinanceOfficer],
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
     * The permission in words, for example "Pengguna: Kelola".
     */
    public function label(string $permission): string
    {
        foreach ($this->groups() as $group) {
            foreach (Ability::cases() as $ability) {
                if ($group->has($ability) && $group->permission($ability) === $permission) {
                    return "{$group->label}: {$ability->label()}";
                }
            }
        }

        return $permission;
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
