<?php

namespace App\Modules\Logistics;

use App\Core\Access\DefaultRole;
use App\Core\Access\PermissionGroup;
use App\Core\Approval\ApprovalType;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Core\ModuleRegistry\ModuleDefinition;
use App\Core\ModuleRegistry\NavItem;
use App\Core\Settings\SettingDefinition;
use App\Core\Settings\SettingType;
use App\Modules\Logistics\Actions\CompleteOrder;
use App\Modules\Logistics\Listeners\ApplyOrderDecision;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\Models\TransportType;
use App\Modules\Logistics\Reports\TransportRecapReport;

final class LogisticsModule extends ModuleDefinition
{
    public const KEY = 'logistics';

    public function key(): string
    {
        return self::KEY;
    }

    public function name(): string
    {
        return 'Logistik';
    }

    public function description(): string
    {
        return 'Order angkutan, volume aktual, dan pembayarannya.';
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
            // Someone may know what a truck costs without knowing any other internal price.
            new PermissionGroup('logistics.rates', 'Tarif dan pembayaran angkutan',
                view: [
                    DefaultRole::CompanyAdministrator,
                    DefaultRole::ProjectManager,
                    DefaultRole::FinanceOfficer,
                    DefaultRole::LogisticsOfficer,
                ],
            ),
        ];
    }

    public function approvalTypes(): array
    {
        return [
            new ApprovalType(TransportOrder::APPROVAL_TYPE, 'Order angkutan', LogisticsAccess::APPROVE, [DefaultRole::ProjectManager, DefaultRole::FinanceOfficer]),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition(
                key: CompleteOrder::TOLERANCE,
                group: 'Angkutan',
                label: 'Batas kelebihan volume angkutan',
                type: SettingType::Percentage,
                default: '10',
                hint: 'Bila biaya menurut volume aktual melebihi yang disetujui lebih dari batas ini, hanya penyetuju angkutan yang bisa mencatatnya.',
                perProject: true,
            ),
        ];
    }

    public function reports(): array
    {
        return [TransportRecapReport::class];
    }

    public function costSource(): string
    {
        return LogisticsCostSource::class;
    }

    public function navigation(): array
    {
        return [new NavItem('Angkutan', 'logistics.orders.index', LogisticsAccess::VIEW, 'truck', ['logistics.orders.*'])];
    }

    public function morphMap(): array
    {
        return [
            'transport_type' => TransportType::class,
            'transport_order' => TransportOrder::class,
        ];
    }

    public function listeners(): array
    {
        return [[ApprovalCompleted::class, ApplyOrderDecision::class]];
    }
}
