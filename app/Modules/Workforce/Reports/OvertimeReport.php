<?php

namespace App\Modules\Workforce\Reports;

use App\Core\Documents\DocumentConfidentiality;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\Report;
use App\Core\Reporting\ReportContent;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportSheet;
use App\Core\Reporting\ReportVersion;
use App\Core\Reporting\SheetColumn;
use App\Core\Settings\Settings;
use App\Models\User;
use App\Modules\Workforce\Queries\ExternalOvertime;
use App\Modules\Workforce\Queries\InternalOvertime;
use App\Modules\Workforce\RecapWages;
use App\Modules\Workforce\WorkerAccess;
use App\Modules\Workforce\WorkerClass;
use App\Modules\Workforce\WorkRecap;
use Illuminate\Database\Query\Builder;

/**
 * Hours that were really worked after the normal working hours, week by week.
 */
final class OvertimeReport extends Report
{
    public const KEY = 'rekap-lembur';

    public function __construct(
        private readonly InternalOvertime $internal,
        private readonly ExternalOvertime $external,
        private readonly RecapWages $wages,
        private readonly Settings $settings,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return 'Rekap lembur';
    }

    public function description(): string
    {
        return 'Jam lembur yang benar-benar dikerjakan. Lembur yang jamnya belum diisi belum masuk.';
    }

    public function summary(ReportVersion $version): string
    {
        return match ($version) {
            ReportVersion::Internal => 'Semua pekerja, dengan pekerjaan, nomor surat, jam, dan upah lemburnya',
            ReportVersion::External => 'Pekerja golongan Eksternal dengan jam lemburnya, tanpa upah',
        };
    }

    protected function permissions(ReportVersion $version): array
    {
        return $version === ReportVersion::Internal ? [WorkerAccess::SEE_OVERTIME, WorkerAccess::EXPORT_OVERTIME] : [WorkerAccess::SEE_OVERTIME];
    }

    public function confidentiality(): DocumentConfidentiality
    {
        return DocumentConfidentiality::ProjectTeam;
    }

    public function hasCategories(): bool
    {
        return false;
    }

    public function countRows(ReportVersion $version, Project $project, ReportFilter $filter): int
    {
        $rows = $this->rows($version, $project, $filter);
        $least = $rows->clone()->getCountForPagination();

        return $least > ReportPrinter::MAX_ROWS ? $least : $least + $this->recap($rows, $project, $filter)->countLines();
    }

    public function countSheetRows(Project $project, ReportFilter $filter): int
    {
        return $this->internal->rows($project, $filter)->getCountForPagination();
    }

    /**
     * Whoever plans overtime prints it too, but only those who may see wages get the amounts.
     */
    public function internal(User $reader, Project $project, ReportFilter $filter): ReportContent
    {
        $recap = $this->recap($this->internal->rows($project, $filter), $project, $filter);
        $showsWages = $reader->can(WorkerAccess::SEE_WAGES, $project);

        return new ReportContent('workforce::pdf.overtime-internal', [
            'recap' => $showsWages ? $this->wages->add($recap, $project) : $recap,
            'showsWages' => $showsWages,
        ], isLandscape: true);
    }

    public function external(Project $project, ReportFilter $filter): ReportContent
    {
        return new ReportContent('workforce::pdf.overtime-external', ['recap' => $this->recap($this->external->rows($project, $filter), $project, $filter)]);
    }

    public function sheet(User $reader, Project $project, ReportFilter $filter): ReportSheet
    {
        $rows = $this->internal->rows($project, $filter);
        $showsWages = $reader->can(WorkerAccess::SEE_WAGES, $project);
        $entries = $showsWages
            ? $this->wages->entries($this->recap($rows, $project, $filter), $project)
            : $rows->get()->map(fn (object $row): array => ['row' => $row]);

        return new ReportSheet([
            SheetColumn::date('Tanggal', 'work_date'),
            SheetColumn::text('Nama pekerja', 'worker_name', 28),
            SheetColumn::text('Kode', 'worker_code', 12),
            SheetColumn::text('Golongan', 'class', 12),
            SheetColumn::text('Jabatan', 'position_name', 20),
            SheetColumn::text('Pekerjaan', 'purpose', 34),
            SheetColumn::text('Nomor surat', 'number', 26),
            SheetColumn::text('Mulai', 'starts_at', 9),
            SheetColumn::text('Selesai', 'ended_at', 9),
            SheetColumn::quantity('Jam', 'hours'),
            ...$showsWages ? [SheetColumn::money('Tarif harian', 'rate'), SheetColumn::money('Upah lembur', 'amount')] : [],
        ], $entries->map(fn (array $entry): array => [
            ...(array) $entry['row'],
            'class' => WorkerClass::from($entry['row']->worker_class)->label(),
            'hours' => round($entry['row']->minutes / 60, 4),
            'rate' => $entry['rate'] ?? null,
            'amount' => $entry['amount'] ?? null,
        ]));
    }

    private function rows(ReportVersion $version, Project $project, ReportFilter $filter): Builder
    {
        return $version === ReportVersion::Internal ? $this->internal->rows($project, $filter) : $this->external->rows($project, $filter);
    }

    private function recap(Builder $rows, Project $project, ReportFilter $filter): WorkRecap
    {
        return WorkRecap::of($rows->get(), $filter, (int) $this->settings->get('workforce.payroll.week_start', $project));
    }
}
