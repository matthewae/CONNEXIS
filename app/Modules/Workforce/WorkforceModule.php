<?php

namespace App\Modules\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Access\PermissionGroup;
use App\Core\Approval\ApprovalType;
use App\Core\Approval\Events\ApprovalCompleted;
use App\Core\ModuleRegistry\ModuleDefinition;
use App\Core\ModuleRegistry\NavItem;
use App\Core\Settings\SettingDefinition;
use App\Core\Settings\SettingType;
use App\Modules\Workforce\Listeners\ApplyCashAdvanceDecision;
use App\Modules\Workforce\Listeners\ApplyCorrection;
use App\Modules\Workforce\Listeners\ApplyOvertimeDecision;
use App\Modules\Workforce\Listeners\ApplyPayrollDecision;
use App\Modules\Workforce\Models\AttendanceCorrection;
use App\Modules\Workforce\Models\AttendanceSheet;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\Models\OvertimeAssignment;
use App\Modules\Workforce\Models\PayrollPeriod;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Reports\AttendanceReport;
use App\Modules\Workforce\Reports\CashAdvanceReport;
use App\Modules\Workforce\Reports\OvertimeReport;
use App\Modules\Workforce\Reports\PayrollReport;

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

    public function approvalTypes(): array
    {
        return [
            new ApprovalType(AttendanceCorrection::APPROVAL_TYPE, 'Koreksi absensi', 'workforce.attendance.approve', [DefaultRole::ProjectManager]),
            new ApprovalType(OvertimeAssignment::APPROVAL_TYPE, 'Lembur', 'workforce.overtime.approve', [DefaultRole::ProjectManager]),
            new ApprovalType(CashAdvance::APPROVAL_TYPE, 'Kasbon', WorkerAccess::APPROVE_WAGES, [DefaultRole::ProjectManager]),
            new ApprovalType(PayrollPeriod::APPROVAL_TYPE, 'Upah mingguan', WorkerAccess::APPROVE_WAGES, [DefaultRole::ProjectManager, DefaultRole::FinanceOfficer]),
        ];
    }

    public function reports(): array
    {
        return [AttendanceReport::class, OvertimeReport::class, PayrollReport::class, CashAdvanceReport::class];
    }

    public function costSource(): string
    {
        return WorkforceCostSource::class;
    }

    public function settings(): array
    {
        return [
            new SettingDefinition(
                key: 'workforce.hours.internal',
                group: 'Jam kerja dan lembur',
                label: 'Jam kerja Internal',
                type: SettingType::TimeRange,
                default: ['from' => '07:00', 'until' => '17:00'],
                perProject: true,
            ),
            new SettingDefinition(
                key: 'workforce.hours.external',
                group: 'Jam kerja dan lembur',
                label: 'Jam kerja Eksternal',
                type: SettingType::TimeRange,
                default: ['from' => '08:00', 'until' => '16:00'],
                perProject: true,
            ),
            new SettingDefinition(
                key: 'workforce.attendance.edit_days',
                group: 'Jam kerja dan lembur',
                label: 'Batas mengubah absensi langsung',
                type: SettingType::WholeNumber,
                default: 2,
                hint: 'Setelah batas ini, perubahan absensi diajukan sebagai koreksi dan perlu disetujui. Dengan 2 hari, absensi Sabtu masih bisa dilengkapi hari Senin.',
                perProject: true,
                max: 31,
                unit: 'hari',
            ),
            new SettingDefinition(
                key: 'workforce.overtime.latest_end',
                group: 'Jam kerja dan lembur',
                label: 'Batas akhir lembur',
                type: SettingType::Time,
                default: '18:00',
                hint: 'Lembur dihitung sejak jam kerja selesai sampai paling lambat jam ini.',
                perProject: true,
            ),
            new SettingDefinition(
                key: 'workforce.overtime.daily_limit',
                group: 'Jam kerja dan lembur',
                label: 'Lembur paling lama sehari',
                type: SettingType::WholeNumber,
                default: 4,
                min: 1,
                max: 12,
                unit: 'jam',
                warnAbove: 4,
                warning: 'PP 35/2021 membatasi lembur paling lama 4 jam sehari.',
            ),
            new SettingDefinition(
                key: 'workforce.overtime.weekly_limit',
                group: 'Jam kerja dan lembur',
                label: 'Lembur paling lama seminggu',
                type: SettingType::WholeNumber,
                default: 18,
                hint: 'Dihitung per pekerja dari semua proyek, dalam satu periode upah.',
                min: 1,
                max: 84,
                unit: 'jam',
                warnAbove: 18,
                warning: 'PP 35/2021 membatasi lembur paling lama 18 jam seminggu.',
            ),
            new SettingDefinition(
                key: 'workforce.overtime.lookback_days',
                group: 'Jam kerja dan lembur',
                label: 'Masa hitung undian lembur',
                type: SettingType::WholeNumber,
                default: 14,
                hint: 'Orang yang lebih jarang lembur selama masa ini lebih berpeluang terpilih. Isi 0 supaya peluang semua orang sama.',
                perProject: true,
                max: 90,
                unit: 'hari',
            ),
            new SettingDefinition(
                key: 'workforce.payroll.week_start',
                group: 'Upah mingguan',
                label: 'Hari pertama periode upah',
                type: SettingType::Weekday,
                default: 7,
                hint: 'Dengan Minggu, satu periode berjalan dari Minggu sampai Sabtu. Rekap absensi mingguan memakai periode yang sama.',
            ),
            new SettingDefinition(
                key: 'workforce.payroll.payday',
                group: 'Upah mingguan',
                label: 'Hari pembayaran upah',
                type: SettingType::Weekday,
                default: 6,
                hint: 'Dihitung dari hari terakhir periode. Dengan Sabtu, upah periode Minggu sampai Sabtu dibayar pada Sabtu itu juga.',
            ),
            new SettingDefinition(
                key: 'workforce.payroll.work_days',
                group: 'Upah mingguan',
                label: 'Hari kerja seminggu',
                type: SettingType::Choice,
                default: '6',
                hint: 'Menentukan upah per jam (PP 35/2021) dan hari istirahat mingguan. Dengan 6 hari: tarif harian x 25 / 173, libur Minggu. Dengan 5 hari: tarif harian x 21 / 173, libur Sabtu dan Minggu.',
                perProject: true,
                options: ['6' => '6 hari, Senin sampai Sabtu', '5' => '5 hari, Senin sampai Jumat'],
            ),
            new SettingDefinition(
                key: 'workforce.payroll.holiday_work',
                group: 'Upah mingguan',
                label: 'Kerja di hari Minggu dan hari libur',
                type: SettingType::Choice,
                default: 'overtime',
                hint: 'PP 35/2021 menghitungnya sebagai lembur: jam kerja biasa 2 kali, jam berikutnya 3 kali, lalu 4 kali upah per jam. Hari libur nasional diisi di halaman Pekerja.',
                perProject: true,
                options: ['overtime' => 'Dibayar sebagai lembur hari libur', 'regular' => 'Dibayar seperti hari biasa'],
            ),
            new SettingDefinition(
                key: 'workforce.payroll.paid_leave',
                group: 'Upah mingguan',
                label: 'Izin dan sakit',
                type: SettingType::Choice,
                default: 'none',
                hint: 'Yang tetap dibayar dihitung satu hari penuh menurut tarif harian.',
                options: ['none' => 'Tidak dibayar', 'sick' => 'Hanya sakit yang dibayar', 'sick_and_leave' => 'Sakit dan izin dibayar'],
            ),
            new SettingDefinition(
                key: 'workforce.payroll.deduction_limit',
                group: 'Upah mingguan',
                label: 'Batas seluruh potongan',
                type: SettingType::Percentage,
                default: '50',
                hint: 'Kasbon dan semua potongan lain bersama-sama tidak melewati bagian ini dari pendapatan satu periode.',
                min: 0,
                max: 100,
                warnAbove: 50,
                warning: 'PP 36/2021 membatasi seluruh potongan upah paling banyak 50% dari setiap pembayaran.',
            ),
            new SettingDefinition(
                key: 'workforce.overtime.pay',
                group: 'Upah lembur',
                label: 'Cara menghitung upah lembur',
                type: SettingType::Choice,
                default: 'multiplied',
                hint: 'PP 35/2021 mewajibkan perhitungan menurut upah per jam. Tarif tetap yang lebih rendah dari hasil rumus itu berisiko dipersoalkan.',
                perProject: true,
                options: ['multiplied' => 'Kelipatan upah per jam', 'fixed' => 'Tarif tetap per jam'],
            ),
            new SettingDefinition(
                key: 'workforce.overtime.first_hour',
                group: 'Upah lembur',
                label: 'Lembur jam pertama',
                type: SettingType::Percentage,
                default: '150',
                hint: 'Persentase dari upah per jam pada hari kerja biasa. PP 35/2021: 150%.',
                perProject: true,
                min: 0,
                max: 1000,
            ),
            new SettingDefinition(
                key: 'workforce.overtime.later_hours',
                group: 'Upah lembur',
                label: 'Lembur jam berikutnya',
                type: SettingType::Percentage,
                default: '200',
                hint: 'Persentase dari upah per jam pada hari kerja biasa. PP 35/2021: 200%.',
                perProject: true,
                min: 0,
                max: 1000,
            ),
            new SettingDefinition(
                key: 'workforce.overtime.fixed_rate',
                group: 'Upah lembur',
                label: 'Tarif tetap lembur',
                type: SettingType::WholeNumber,
                default: 0,
                hint: 'Hanya dipakai bila cara menghitungnya tarif tetap.',
                perProject: true,
                max: 10_000_000,
                unit: 'rupiah per jam',
            ),
            new SettingDefinition(
                key: 'workforce.cash_advance.payday',
                group: 'Kasbon',
                label: 'Hari pembayaran kasbon',
                type: SettingType::Weekday,
                default: 3,
            ),
            new SettingDefinition(
                key: 'workforce.cash_advance.deduction_cap',
                group: 'Kasbon',
                label: 'Batas potongan kasbon',
                type: SettingType::Percentage,
                default: '30',
                hint: 'Bagian terbesar dari pendapatan satu periode yang boleh dipotong. Sisanya dibawa ke periode berikutnya.',
                min: 0,
                max: 100,
                warnAbove: 50,
                warning: 'PP 36/2021 membatasi seluruh potongan upah paling banyak 50% dari setiap pembayaran.',
            ),
        ];
    }

    public function navigation(): array
    {
        return [
            new NavItem('Absensi', 'workforce.attendance.index', WorkerAccess::VIEW, 'calendar', ['workforce.attendance.*', 'workforce.corrections.*']),
            new NavItem('Lembur', 'workforce.overtime.index', WorkerAccess::SEE_OVERTIME, 'clock', ['workforce.overtime.*']),
            new NavItem('Kasbon', 'workforce.cash-advances.index', WorkerAccess::SEE_WAGES, 'cash', ['workforce.cash-advances.*']),
            new NavItem('Upah mingguan', 'workforce.payroll.index', WorkerAccess::SEE_WAGES, 'wallet', ['workforce.payroll.*']),
            new NavItem('Pekerja proyek', 'workforce.crew.index', WorkerAccess::VIEW, 'hard-hat'),
        ];
    }

    public function companyNavigation(): array
    {
        return [new NavItem('Pekerja', 'workforce.workers.index', WorkerAccess::VIEW, 'hard-hat', ['workforce.workers.*', 'workforce.positions.*', 'workforce.holidays.*'])];
    }

    public function morphMap(): array
    {
        return [
            'worker' => Worker::class,
            'attendance_sheet' => AttendanceSheet::class,
            'attendance_correction' => AttendanceCorrection::class,
            'overtime_assignment' => OvertimeAssignment::class,
            'cash_advance' => CashAdvance::class,
            'payroll_period' => PayrollPeriod::class,
        ];
    }

    public function listeners(): array
    {
        return [
            [ApprovalCompleted::class, ApplyCorrection::class],
            [ApprovalCompleted::class, ApplyOvertimeDecision::class],
            [ApprovalCompleted::class, ApplyCashAdvanceDecision::class],
            [ApprovalCompleted::class, ApplyPayrollDecision::class],
        ];
    }

    public function nightlyChecks(): array
    {
        return [CheckIdentities::class];
    }
}
