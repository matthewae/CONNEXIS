<?php

namespace App\Modules\Workforce\Reports;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\InternalReport;
use App\Core\Reporting\ReportContent;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportSheet;
use App\Core\Reporting\ReportVersion;
use App\Core\Reporting\SheetColumn;
use App\Models\User;
use App\Modules\Workforce\Models\Payslip;
use App\Modules\Workforce\PayrollSheet;
use App\Modules\Workforce\Queries\ApprovedPayslips;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Database\Eloquent\Collection;

/**
 * Approved wages week by week, and which of them are paid.
 */
final class PayrollReport extends InternalReport
{
    public const KEY = 'rekap-upah';

    public function __construct(private readonly ApprovedPayslips $payslips) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return 'Rekap upah';
    }

    public function description(): string
    {
        return 'Upah mingguan yang sudah disetujui dan riwayat pembayarannya. Satu minggu masuk ke tanggal hari terakhirnya.';
    }

    public function summary(ReportVersion $version): string
    {
        return 'Pendapatan, potongan, kasbon, upah yang diterima, dan tanggal bayarnya';
    }

    protected function permissions(ReportVersion $version): array
    {
        return [WorkerAccess::SEE_WAGES, WorkerAccess::EXPORT_WAGES];
    }

    public function hasCategories(): bool
    {
        return false;
    }

    public function countRows(ReportVersion $version, Project $project, ReportFilter $filter): int
    {
        return $this->payslips->rows($project, $filter)->count();
    }

    public function internal(User $reader, Project $project, ReportFilter $filter): ReportContent
    {
        $payslips = $this->payslips->rows($project, $filter)->get();

        return new ReportContent('workforce::pdf.payroll', [
            'sheets' => $payslips->groupBy('payroll_period_id')->map(fn (Collection $own): PayrollSheet => new PayrollSheet($own->values()))->values(),
            'all' => new PayrollSheet($payslips),
        ], isLandscape: true);
    }

    public function sheet(User $reader, Project $project, ReportFilter $filter): ReportSheet
    {
        return new ReportSheet([
            SheetColumn::date('Dari tanggal', 'starts_on'),
            SheetColumn::date('Sampai tanggal', 'ends_on'),
            SheetColumn::text('Nomor', 'number', 26),
            SheetColumn::text('Nama pekerja', 'worker_name', 28),
            SheetColumn::text('Kode', 'worker_code', 12),
            SheetColumn::text('Golongan', 'class', 12),
            SheetColumn::text('Jabatan', 'position_name', 20),
            SheetColumn::money('Kehadiran', 'attendance_earnings'),
            SheetColumn::money('Lembur', 'overtime_earnings'),
            SheetColumn::money('Tambahan', 'other_earnings'),
            SheetColumn::money('Potongan lain', 'other_deductions'),
            SheetColumn::money('Potongan kasbon', 'cash_advance_deduction'),
            SheetColumn::money('Diterima', 'net_pay'),
            SheetColumn::date('Dibayar', 'paid_on'),
            SheetColumn::text('Dicatat oleh', 'payer', 24),
        ], $this->payslips->rows($project, $filter)->lazy(500)->map(fn (Payslip $payslip): array => [
            ...$payslip->only('attendance_earnings', 'overtime_earnings', 'other_earnings', 'other_deductions', 'cash_advance_deduction', 'net_pay'),
            'starts_on' => $payslip->period->starts_on,
            'ends_on' => $payslip->period->ends_on,
            'number' => $payslip->period->number,
            'worker_name' => $payslip->worker->name,
            'worker_code' => $payslip->worker->code,
            'class' => $payslip->worker->class->label(),
            'position_name' => $payslip->worker->position->name,
            'paid_on' => $payslip->paid_on,
            'payer' => $payslip->payer?->name,
        ]));
    }
}
