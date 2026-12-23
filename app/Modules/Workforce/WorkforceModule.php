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
use App\Modules\Workforce\Listeners\ApplyCorrection;
use App\Modules\Workforce\Models\AttendanceCorrection;
use App\Modules\Workforce\Models\AttendanceSheet;
use App\Modules\Workforce\Models\Worker;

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
        ];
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
                key: 'workforce.payroll.week_start',
                group: 'Upah mingguan',
                label: 'Hari pertama periode upah',
                type: SettingType::Weekday,
                default: 7,
                hint: 'Dengan Minggu, satu periode berjalan dari Minggu sampai Sabtu. Rekap absensi mingguan memakai periode yang sama.',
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
            new NavItem('Pekerja proyek', 'workforce.crew.index', WorkerAccess::VIEW, 'hard-hat'),
        ];
    }

    public function companyNavigation(): array
    {
        return [new NavItem('Pekerja', 'workforce.workers.index', WorkerAccess::VIEW, 'hard-hat', ['workforce.workers.*', 'workforce.positions.*'])];
    }

    public function morphMap(): array
    {
        return ['worker' => Worker::class, 'attendance_sheet' => AttendanceSheet::class, 'attendance_correction' => AttendanceCorrection::class];
    }

    public function listeners(): array
    {
        return [[ApprovalCompleted::class, ApplyCorrection::class]];
    }

    public function nightlyChecks(): array
    {
        return [CheckIdentities::class];
    }
}
