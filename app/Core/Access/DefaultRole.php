<?php

namespace App\Core\Access;

/**
 * Roles created during installation. Their permissions can be changed afterwards by a super administrator.
 */
enum DefaultRole: string
{
    case SuperAdministrator = 'super-administrator';
    case CompanyAdministrator = 'company-administrator';
    case ProjectManager = 'project-manager';
    case SiteSupervisor = 'site-supervisor';
    case ProcurementOfficer = 'procurement-officer';
    case WarehouseOfficer = 'warehouse-officer';
    case WorkforceAdministrator = 'workforce-administrator';
    case FinanceOfficer = 'finance-officer';
    case EquipmentOfficer = 'equipment-officer';
    case LogisticsOfficer = 'logistics-officer';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdministrator => 'Super Administrator',
            self::CompanyAdministrator => 'Administrator Perusahaan',
            self::ProjectManager => 'Manajer Proyek',
            self::SiteSupervisor => 'Pengawas Lapangan',
            self::ProcurementOfficer => 'Petugas Pengadaan',
            self::WarehouseOfficer => 'Petugas Gudang',
            self::WorkforceAdministrator => 'Admin Tenaga Kerja',
            self::FinanceOfficer => 'Petugas Keuangan',
            self::EquipmentOfficer => 'Petugas Alat',
            self::LogisticsOfficer => 'Petugas Logistik',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SuperAdministrator => 'Akses penuh, termasuk mengubah peran dan izin.',
            self::CompanyAdministrator => 'Mengelola akun, proyek, dan pemberi kerja.',
            self::ProjectManager => 'Memimpin proyek dan menyetujui pengajuan.',
            self::SiteSupervisor => 'Mencatat kegiatan dan kebutuhan di lapangan.',
            self::ProcurementOfficer => 'Mengurus permintaan barang dan pembelian.',
            self::WarehouseOfficer => 'Menerima barang dan mencatat stok.',
            self::WorkforceAdministrator => 'Mengurus absensi, lembur, kasbon, dan upah.',
            self::FinanceOfficer => 'Menyetujui pembayaran dan memeriksa biaya.',
            self::EquipmentOfficer => 'Mencatat pemakaian dan kondisi alat.',
            self::LogisticsOfficer => 'Mengatur angkutan dan pembayarannya.',
        };
    }

    /**
     * Company-only roles always cover every project, so they cannot be assigned inside one project.
     */
    public function isCompanyOnly(): bool
    {
        return in_array($this, [self::SuperAdministrator, self::CompanyAdministrator], true);
    }
}
