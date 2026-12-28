<?php

namespace App\Modules\Equipment;

use App\Core\Access\DefaultRole;
use App\Core\Access\PermissionGroup;
use App\Core\Approval\ApprovalType;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Core\Catalog\Events\ItemCountingChanging;
use App\Core\ModuleRegistry\ModuleDefinition;
use App\Core\ModuleRegistry\NavItem;
use App\Core\Settings\SettingDefinition;
use App\Core\Settings\SettingType;
use App\Modules\Equipment\Listeners\ApplyRentalDecision;
use App\Modules\Equipment\Listeners\CancelPurchasedUnits;
use App\Modules\Equipment\Listeners\KeepItemCounting;
use App\Modules\Equipment\Listeners\RegisterPurchasedUnits;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentRate;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentRentalCharge;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\Reports\EquipmentRecapReport;
use App\Modules\Equipment\Reports\EquipmentUsageReport;
use App\Modules\Procurement\Events\GoodsReceiptCancelled;
use App\Modules\Procurement\Events\GoodsReceived;

final class EquipmentModule extends ModuleDefinition
{
    public const KEY = 'equipment';

    public function key(): string
    {
        return self::KEY;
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
            new PermissionGroup('equipment.rentals', 'Sewa alat',
                view: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::ProcurementOfficer,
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

    public function approvalTypes(): array
    {
        return [
            new ApprovalType(EquipmentRental::APPROVAL_TYPE, 'Sewa alat', EquipmentAccess::APPROVE_RENTALS, [DefaultRole::ProjectManager, DefaultRole::FinanceOfficer]),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition(
                key: 'equipment.usage.edit_days',
                group: 'Alat',
                label: 'Batas mengubah pemakaian alat',
                type: SettingType::WholeNumber,
                default: 7,
                hint: 'Setelah batas ini, pemakaian harian hanya bisa diubah oleh yang berwenang menyetujui alat, misalnya Manajer Proyek.',
                perProject: true,
                max: 60,
                unit: 'hari',
            ),
            new SettingDefinition(
                key: 'equipment.rental.reminder_days',
                group: 'Alat',
                label: 'Pengingat sebelum masa sewa berakhir',
                type: SettingType::WholeNumber,
                default: 3,
                hint: 'Pengingat dikirim sekali, ke yang mengurus sewa dan petugas alat di proyek itu.',
                perProject: true,
                max: 30,
                unit: 'hari',
            ),
        ];
    }

    public function reports(): array
    {
        return [EquipmentRecapReport::class, EquipmentUsageReport::class];
    }

    public function costSource(): string
    {
        return EquipmentCostSource::class;
    }

    public function navigation(): array
    {
        return [
            new NavItem('Alat', 'equipment.site.index', EquipmentAccess::VIEW, 'excavator', ['equipment.site.*', 'equipment.movements.*', 'equipment.usage.*']),
            new NavItem('Sewa alat', 'equipment.rentals.index', EquipmentAccess::VIEW_RENTALS, 'calendar', ['equipment.rentals.*']),
        ];
    }

    public function companyNavigation(): array
    {
        return [new NavItem('Daftar alat', 'equipment.units.index', EquipmentAccess::VIEW, 'excavator', ['equipment.units.*', 'equipment.store.*', 'equipment.rates.*'])];
    }

    public function morphMap(): array
    {
        return [
            'equipment_unit' => EquipmentUnit::class,
            'equipment_movement' => EquipmentMovement::class,
            'equipment_rate' => EquipmentRate::class,
            'equipment_usage' => EquipmentUsage::class,
            'equipment_rental' => EquipmentRental::class,
            'equipment_rental_charge' => EquipmentRentalCharge::class,
        ];
    }

    public function listeners(): array
    {
        return [
            [ItemCountingChanging::class, KeepItemCounting::class],
            [GoodsReceived::class, RegisterPurchasedUnits::class],
            [GoodsReceiptCancelled::class, CancelPurchasedUnits::class],
            [ApprovalCompleted::class, ApplyRentalDecision::class],
        ];
    }

    public function nightlyChecks(): array
    {
        return [CheckRentalEnds::class];
    }
}
