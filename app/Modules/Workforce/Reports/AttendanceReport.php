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
use App\Modules\Workforce\AttendanceStatus;
use App\Modules\Workforce\Queries\ExternalAttendance;
use App\Modules\Workforce\Queries\InternalAttendance;
use App\Modules\Workforce\RecapWages;
use App\Modules\Workforce\WorkerAccess;
use App\Modules\Workforce\WorkerClass;
use App\Modules\Workforce\WorkRecap;
use Illuminate\Database\Query\Builder;

/**
 * Who worked on which days, week by week, with a total for every worker and position.
 */
final class AttendanceReport extends Report
{
    public const KEY = 'rekap-kehadiran';

    public function __construct(
        private readonly InternalAttendance $internal,
        private readonly ExternalAttendance $external,
        private readonly RecapWages $wages,
        private readonly Settings $settings,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return 'Rekap kehadiran';
    }

    public function description(): string
    {
        return 'Kehadiran harian per minggu, dengan jumlah hari kerja per pekerja dan per jabatan.';
    }

    public function summary(ReportVersion $version): string
    {
        return match ($version) {
            ReportVersion::Internal => 'Semua pekerja, dengan izin, sakit, tarif, dan upahnya',
            ReportVersion::External => 'Pekerja golongan Eksternal dengan jabatan dan hari kerjanya, tanpa tarif dan upah',
        };
    }

    protected function permissions(ReportVersion $version): array
    {
        return $version === ReportVersion::Internal ? [WorkerAccess::VIEW, WorkerAccess::EXPORT] : [WorkerAccess::VIEW];
    }

    public function confidentiality(): DocumentConfidentiality
    {
        return DocumentConfidentiality::ProjectTeam;
    }

    public function hasCategories(): bool
    {
        return false;
    }

    /**
     * A line covers at most seven days, so a period with far too many days is refused before it is read.
     */
    public function countRows(ReportVersion $version, Project $project, ReportFilter $filter): int
    {
        $rows = $this->rows($version, $project, $filter);
        $least = (int) ceil($rows->clone()->getCountForPagination() / 7);

        return $least > ReportPrinter::MAX_ROWS ? $least : $this->recap($rows, $project, $filter)->countLines();
    }

    public function countSheetRows(Project $project, ReportFilter $filter): int
    {
        return $this->internal->rows($project, $filter)->getCountForPagination();
    }

    /**
     * Whoever keeps the attendance prints it too, but only those who may see wages get the amounts.
     */
    public function internal(User $reader, Project $project, ReportFilter $filter): ReportContent
    {
        $recap = $this->recap($this->internal->rows($project, $filter), $project, $filter);
        $showsWages = $reader->can(WorkerAccess::SEE_WAGES, $project);

        return new ReportContent('workforce::pdf.attendance-internal', [
            'recap' => $showsWages ? $this->wages->add($recap, $project) : $recap,
            'showsWages' => $showsWages,
        ], isLandscape: true);
    }

    public function external(Project $project, ReportFilter $filter): ReportContent
    {
        return new ReportContent('workforce::pdf.attendance-external', ['recap' => $this->recap($this->external->rows($project, $filter), $project, $filter)]);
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
            SheetColumn::text('Kehadiran', 'attendance', 16),
            SheetColumn::text('Masuk', 'checked_in_at', 9),
            SheetColumn::text('Pulang', 'checked_out_at', 9),
            SheetColumn::quantity('Hari kerja', 'day_fraction'),
            ...$showsWages ? [SheetColumn::money('Tarif harian', 'rate'), SheetColumn::money('Upah', 'amount')] : [],
        ], $entries->map(fn (array $entry): array => [
            ...(array) $entry['row'],
            'class' => WorkerClass::from($entry['row']->worker_class)->label(),
            'attendance' => AttendanceStatus::from($entry['row']->status)->label(),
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
