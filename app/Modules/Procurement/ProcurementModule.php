<?php

namespace App\Modules\Procurement;

use App\Core\Access\DefaultRole;
use App\Core\Access\PermissionGroup;
use App\Core\ModuleRegistry\ModuleDefinition;

final class ProcurementModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'procurement';
    }

    public function name(): string
    {
        return 'Pengadaan';
    }

    public function description(): string
    {
        return 'Permintaan barang, pembelian, dan penerimaan.';
    }

    public function icon(): string
    {
        return 'clipboard';
    }

    public function dependencies(): array
    {
        return ['inventory'];
    }

    public function isSupporting(): bool
    {
        return true;
    }

    public function permissionGroups(): array
    {
        return [
            new PermissionGroup('procurement.requests', 'Permintaan barang',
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
                manage: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::SiteSupervisor,
                    DefaultRole::ProcurementOfficer,
                    DefaultRole::WarehouseOfficer,
                    DefaultRole::EquipmentOfficer,
                ],
                approve: [DefaultRole::ProjectManager],
                export: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::ProcurementOfficer,
                    DefaultRole::FinanceOfficer,
                ],
            ),
            new PermissionGroup('procurement.orders', 'Pesanan pembelian (PO)',
                view: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::ProcurementOfficer,
                    DefaultRole::WarehouseOfficer,
                    DefaultRole::FinanceOfficer,
                    DefaultRole::EquipmentOfficer,
                ],
                manage: [DefaultRole::CompanyAdministrator, DefaultRole::ProcurementOfficer],
                approve: [DefaultRole::ProjectManager, DefaultRole::FinanceOfficer],
                export: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::ProcurementOfficer,
                    DefaultRole::FinanceOfficer,
                ],
            ),
        ];
    }
}
