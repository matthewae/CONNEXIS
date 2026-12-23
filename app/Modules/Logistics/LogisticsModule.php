<?php

namespace App\Modules\Logistics;

use App\Core\Access\DefaultRole;
use App\Core\Access\PermissionGroup;
use App\Core\ModuleRegistry\ModuleDefinition;

final class LogisticsModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'logistics';
    }

    public function name(): string
    {
        return 'Logistik';
    }

    public function description(): string
    {
        return 'Angkutan, ritase, dan pembayaran transporter.';
    }

    public function icon(): string
    {
        return 'truck';
    }

    public function permissionGroups(): array
    {
        return [
            new PermissionGroup('logistics', 'Logistik',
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
                manage: [DefaultRole::SiteSupervisor, DefaultRole::LogisticsOfficer],
                approve: [DefaultRole::ProjectManager, DefaultRole::FinanceOfficer],
                export: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::FinanceOfficer,
                    DefaultRole::LogisticsOfficer,
                ],
            ),
        ];
    }
}
