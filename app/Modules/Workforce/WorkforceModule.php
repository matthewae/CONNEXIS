<?php

namespace App\Modules\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Access\PermissionGroup;
use App\Core\ModuleRegistry\ModuleDefinition;

final class WorkforceModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'workforce';
    }

    public function name(): string
    {
        return 'Tenaga Kerja';
    }

    public function description(): string
    {
        return 'Data pekerja, absensi, lembur, kasbon, dan upah.';
    }

    public function icon(): string
    {
        return 'hard-hat';
    }

    public function permissionGroups(): array
    {
        return [
            new PermissionGroup('workforce.attendance', 'Pekerja dan absensi',
                view: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::SiteSupervisor,
                    DefaultRole::WorkforceAdministrator,
                    DefaultRole::FinanceOfficer,
                ],
                manage: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::SiteSupervisor,
                    DefaultRole::WorkforceAdministrator,
                ],
                approve: [DefaultRole::ProjectManager],
                export: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::WorkforceAdministrator,
                    DefaultRole::FinanceOfficer,
                ],
            ),
            new PermissionGroup('workforce.overtime', 'Lembur',
                view: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::SiteSupervisor,
                    DefaultRole::WorkforceAdministrator,
                    DefaultRole::FinanceOfficer,
                ],
                manage: [DefaultRole::SiteSupervisor, DefaultRole::WorkforceAdministrator],
                approve: [DefaultRole::ProjectManager],
                export: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::WorkforceAdministrator,
                    DefaultRole::FinanceOfficer,
                ],
            ),
            new PermissionGroup('workforce.payroll', 'Kasbon dan upah',
                view: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::SiteSupervisor,
                    DefaultRole::WorkforceAdministrator,
                    DefaultRole::FinanceOfficer,
                ],
                manage: [DefaultRole::WorkforceAdministrator],
                approve: [DefaultRole::ProjectManager, DefaultRole::FinanceOfficer],
                export: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::WorkforceAdministrator,
                    DefaultRole::FinanceOfficer,
                ],
            ),
        ];
    }
}
