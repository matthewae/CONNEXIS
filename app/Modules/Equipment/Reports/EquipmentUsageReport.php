<?php

namespace App\Modules\Equipment\Reports;

use App\Core\Projects\Models\Project;
use App\Core\Reporting\InternalReport;
use App\Core\Reporting\ReportContent;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportSheet;
use App\Core\Reporting\ReportVersion;
use App\Core\Reporting\SheetColumn;
use App\Models\User;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\Queries\DailyUsage;
use App\Modules\Equipment\Queries\UnitRecap;
use App\Modules\Equipment\UsageState;

/**
 * Whether equipment is worth its place on site. It shows no price, so whoever looks after the equipment can
 * print it.
 */
final class EquipmentUsageReport extends InternalReport
{
    public const KEY = 'pemakaian-alat';

    public function __construct(
        private readonly UnitRecap $units,
        private readonly DailyUsage $usage,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return 'Pemakaian alat per unit';
    }

    public function description(): string
    {
        return 'Hari setiap unit di proyek: dipakai, menganggur, rusak, atau belum diisi.';
    }

    public function summary(ReportVersion $version): string
    {
        return 'Hari dan jam kerja setiap unit, tanpa harga. Excel berisi catatan per tanggal';
    }

    protected function permissions(ReportVersion $version): array
    {
        return [EquipmentAccess::EXPORT];
    }

    public function countRows(ReportVersion $version, Project $project, ReportFilter $filter): int
    {
        return $this->units->count($project, $filter);
    }

    public function countSheetRows(Project $project, ReportFilter $filter): int
    {
        return $this->usage->entries($project, $filter)->count();
    }

    public function internal(User $reader, Project $project, ReportFilter $filter): ReportContent
    {
        return new ReportContent('equipment::pdf.unit-usage', ['units' => $this->units->rows($project, $filter)], isLandscape: true);
    }

    public function sheet(User $reader, Project $project, ReportFilter $filter): ReportSheet
    {
        return new ReportSheet([
            SheetColumn::date('Tanggal', 'occurred_on'),
            SheetColumn::text('Alat', 'item_name', 34),
            SheetColumn::text('Kode barang', 'item_code', 12),
            SheetColumn::text('Kode unit', 'unit_code', 12),
            SheetColumn::text('Nomor seri', 'serial_number', 18),
            SheetColumn::text('Keadaan', 'state', 16),
            SheetColumn::quantity('Hari pakai', 'days'),
            SheetColumn::quantity('Jam pakai', 'hours'),
            SheetColumn::text('Catatan', 'notes', 40),
        ], $this->usage->entries($project, $filter)->cursor()->map(function (object $row): array {
            $state = UsageState::from($row->state);

            return [...(array) $row, 'state' => $state->label(), 'days' => $state->days()];
        }));
    }
}
