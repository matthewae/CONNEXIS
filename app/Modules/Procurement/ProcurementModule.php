<?php

namespace App\Modules\Procurement;

use App\Core\Access\DefaultRole;
use App\Core\Access\PermissionGroup;
use App\Core\Approval\ApprovalType;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Core\Catalog\Events\ItemCountingChanging;
use App\Core\ModuleRegistry\ModuleDefinition;
use App\Core\ModuleRegistry\NavItem;
use App\Core\Settings\SettingDefinition;
use App\Core\Settings\SettingType;
use App\Modules\Procurement\Actions\TrackFulfilment;
use App\Modules\Procurement\Contracts\RequestFulfilment;
use App\Modules\Procurement\Listeners\ApplyApproval;
use App\Modules\Procurement\Listeners\KeepItemCounting;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Requisition;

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
                    DefaultRole::ProjectManager,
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

    public function approvalTypes(): array
    {
        return [
            new ApprovalType(Requisition::APPROVAL_TYPE, 'Permintaan barang', 'procurement.requests.approve', [DefaultRole::ProjectManager]),
            new ApprovalType(PurchaseOrder::APPROVAL_TYPE, 'Pesanan pembelian (PO)', 'procurement.orders.approve', [DefaultRole::ProjectManager, DefaultRole::FinanceOfficer]),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition(
                key: 'procurement.tax.rate',
                group: 'Pembelian',
                label: 'Tarif PPN',
                type: SettingType::Percentage,
                default: '12',
                hint: 'Dipakai pada PO dan pembelian tunai yang dikenai PPN, sesuai tanggalnya.',
            ),
            new SettingDefinition(
                key: 'procurement.tax.portion',
                group: 'Pembelian',
                label: 'Dasar pengenaan PPN',
                type: SettingType::Choice,
                default: '11/12',
                hint: 'Dengan tarif 12% dan dasar 11/12, PPN yang dibayar sama dengan 11% dari harga.',
                options: ['11/12' => '11/12 dari harga', '1/1' => 'Seluruh harga'],
            ),
            new SettingDefinition(
                key: 'procurement.tax.in_cost',
                group: 'Pembelian',
                label: 'PPN pembelian dihitung sebagai biaya',
                type: SettingType::YesNo,
                default: true,
                hint: 'Pilih Tidak bila perusahaan mengkreditkan PPN masukan. Biaya barang lalu dihitung tanpa PPN.',
            ),
            new SettingDefinition(
                key: 'procurement.direct.limit',
                group: 'Pembelian',
                label: 'Batas beli tunai sekali belanja',
                type: SettingType::WholeNumber,
                default: 5000000,
                hint: 'Belanja di atas batas ini harus lewat PO. Isi 0 bila beli tunai tidak boleh.',
                perProject: true,
                max: 1000000000,
                unit: 'rupiah',
            ),
            new SettingDefinition(
                key: 'procurement.receipt.required',
                group: 'Pembelian',
                label: 'Bon wajib sebelum barang masuk stok',
                type: SettingType::YesNo,
                default: true,
                hint: 'Berlaku untuk penerimaan barang dan beli tunai.',
            ),
        ];
    }

    public function navigation(): array
    {
        return [
            new NavItem('Permintaan barang', 'procurement.requisitions.index', 'procurement.requests.view', 'clipboard', ['procurement.requisitions.*']),
            new NavItem('Pembelian', 'procurement.orders.index', 'procurement.orders.view', 'cart', ['procurement.orders.*', 'procurement.receipts.*']),
        ];
    }

    public function morphMap(): array
    {
        return ['requisition' => Requisition::class, 'purchase_order' => PurchaseOrder::class, 'goods_receipt' => GoodsReceipt::class];
    }

    public function bindings(): array
    {
        return [RequestFulfilment::class => TrackFulfilment::class];
    }

    public function listeners(): array
    {
        return [
            [ApprovalCompleted::class, ApplyApproval::class],
            [ItemCountingChanging::class, KeepItemCounting::class],
        ];
    }
}
