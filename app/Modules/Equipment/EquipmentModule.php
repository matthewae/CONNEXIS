<?php

namespace App\Modules\Equipment;

use App\Core\Access\DefaultRole;
use App\Core\Access\PermissionGroup;
use App\Core\ModuleRegistry\ModuleDefinition;

final class EquipmentModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'equipment';
    }

    public function name(): string
    {
        return 'Alat';
    }

    public function description(): string
    {
        return 'Daftar alat, pemakaian, sewa, dan kondisinya.';
    }

    public function icon(): string
    {
        return 'excavator';
    }

    public function dependencies(): array
    {
        return ['procurement', 'inventory'];
    }

    public function permissionGroups(): array
    {
        return [
            new PermissionGroup('equipment', 'Alat',
                view: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::SiteSupervisor,
                    DefaultRole::ProcurementOfficer,
                    DefaultRole::WarehouseOfficer,
                    DefaultRole::FinanceOfficer,
                    DefaultRole::EquipmentOfficer,
                    DefaultRole::LogisticsOfficer,
                ],
                manage: [DefaultRole::SiteSupervisor, DefaultRole::EquipmentOfficer],
                approve: [DefaultRole::ProjectManager],
                export: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::FinanceOfficer,
                    DefaultRole::EquipmentOfficer,
                ],
            ),
        ];
    }
}
