<?php

namespace App\Modules\Inventory;

use App\Core\Access\DefaultRole;
use App\Core\Access\PermissionGroup;
use App\Core\ModuleRegistry\ModuleDefinition;

final class InventoryModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'inventory';
    }

    public function name(): string
    {
        return 'Persediaan';
    }

    public function description(): string
    {
        return 'Penerimaan barang dan pergerakan stok.';
    }

    public function icon(): string
    {
        return 'warehouse';
    }

    public function isSupporting(): bool
    {
        return true;
    }

    public function permissionGroups(): array
    {
        return [
            new PermissionGroup('inventory', 'Penerimaan dan stok',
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
                manage: [DefaultRole::WarehouseOfficer],
                approve: [DefaultRole::ProjectManager],
                export: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::WarehouseOfficer,
                    DefaultRole::FinanceOfficer,
                ],
            ),
        ];
    }
}
