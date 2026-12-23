<?php

namespace App\Modules\Inventory;

use App\Core\Access\DefaultRole;
use App\Core\Access\PermissionGroup;
use App\Core\Approval\ApprovalType;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Core\Catalog\Events\ItemCountingChanging;
use App\Core\ModuleRegistry\ModuleDefinition;
use App\Core\ModuleRegistry\NavItem;
use App\Modules\Inventory\Actions\StockWriter;
use App\Modules\Inventory\Contracts\StockLedger;
use App\Modules\Inventory\Contracts\StockRecorder;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Inventory\Listeners\ApplyApproval;
use App\Modules\Inventory\Listeners\KeepItemCounting;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\Queries\LedgerQuery;
use App\Modules\Inventory\Queries\WarehouseAccess;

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

    public function approvalTypes(): array
    {
        return [
            new ApprovalType(StockDocument::APPROVAL_TYPE, 'Selisih stok', 'inventory.approve', [DefaultRole::ProjectManager]),
        ];
    }

    public function navigation(): array
    {
        return [
            new NavItem('Gudang dan stok', 'inventory.stock.index', 'inventory.view', 'warehouse', ['inventory.*']),
        ];
    }

    public function morphMap(): array
    {
        return ['stock_document' => StockDocument::class];
    }

    public function listeners(): array
    {
        return [
            [ApprovalCompleted::class, ApplyApproval::class],
            [ItemCountingChanging::class, KeepItemCounting::class],
        ];
    }

    public function bindings(): array
    {
        return [
            StockRecorder::class => StockWriter::class,
            StockLedger::class => LedgerQuery::class,
            WarehouseDirectory::class => WarehouseAccess::class,
        ];
    }

    public function nightlyChecks(): array
    {
        return [CheckBalances::class];
    }
}
