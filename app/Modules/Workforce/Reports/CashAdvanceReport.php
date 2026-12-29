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
use App\Modules\Workforce\Queries\CashAdvanceMovements;
use App\Modules\Workforce\WorkerAccess;

/**
 * What workers owed at the start, what they received and repaid, and what they still owe.
 */
final class CashAdvanceReport extends InternalReport
{
    public const KEY = 'rekap-kasbon';

    public function __construct(private readonly CashAdvanceMovements $movements) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return 'Rekap kasbon';
    }

    public function description(): string
    {
        return 'Kasbon yang sudah dibayar ke pekerja, pengembaliannya, dan sisanya.';
    }

    public function summary(ReportVersion $version): string
    {
        return 'Sisa kasbon setiap pekerja sebelum dan sesudah periode ini, dengan rincian per tanggal';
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
        return $this->movements->balances($project, $filter)->getCountForPagination() + $this->movements->rows($project, $filter)->getCountForPagination();
    }

    public function internal(User $reader, Project $project, ReportFilter $filter): ReportContent
    {
        return new ReportContent('workforce::pdf.cash-advances', [
            'balances' => $this->movements->balances($project, $filter)->get(),
            'movements' => $this->movements->rows($project, $filter)->get(),
        ]);
    }

    /**
     * What was owed before comes first, so that the difference of both amounts is what is owed now.
     */
    public function sheet(User $reader, Project $project, ReportFilter $filter): ReportSheet
    {
        $before = $this->movements->balances($project, $filter)->get()
            ->filter(fn (object $row): bool => (float) $row->owed_before !== 0.0)
            ->map(fn (object $row): array => [...(array) $row, 'event' => 'Sisa sebelum periode ini', 'occurred_on' => null, 'number' => null, 'note' => null, 'given' => $row->owed_before, 'repaid' => null]);
        $during = $this->movements->rows($project, $filter)->get()
            ->map(fn (object $row): array => [...(array) $row, 'event' => self::event($row->kind), 'given' => (float) $row->given === 0.0 ? null : $row->given, 'repaid' => (float) $row->repaid === 0.0 ? null : $row->repaid]);

        return new ReportSheet([
            SheetColumn::date('Tanggal', 'occurred_on'),
            SheetColumn::text('Nama pekerja', 'worker_name', 28),
            SheetColumn::text('Kode', 'worker_code', 12),
            SheetColumn::text('Nomor kasbon', 'number', 26),
            SheetColumn::text('Kejadian', 'event', 26),
            SheetColumn::text('Keterangan', 'note', 34),
            SheetColumn::money('Kasbon', 'given'),
            SheetColumn::money('Pengembalian', 'repaid'),
        ], $before->concat($during));
    }

    public static function event(string $kind): string
    {
        return match ($kind) {
            CashAdvanceMovements::PAID => 'Kasbon dibayar',
            CashAdvanceMovements::DEDUCTED => 'Dipotong dari upah',
            default => 'Dikembalikan tunai',
        };
    }
}
