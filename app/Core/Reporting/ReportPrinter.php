<?php

namespace App\Core\Reporting;

use App\Core\Catalog\Models\ItemCategory;
use App\Core\Costing\UnpricedCosts;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Prints a report as PDF and marks every page with the version.
 */
final class ReportPrinter
{
    /** PDF files are made in PHP. This many rows take about 5 seconds and 170 MB, and shared hosting allows 256 MB. */
    public const MAX_ROWS = 750;

    /** An Excel file is written faster, but has to fit in memory. */
    public const MAX_SHEET_ROWS = 10000;

    public const INTERNAL_MARK = 'Internal, tidak untuk diedarkan';

    public const PREVIEW_MARK = 'Pratinjau, belum diterbitkan';

    public function __construct(
        private readonly PdfRenderer $pdf,
        private readonly CompanyProfile $company,
        private readonly UnpricedCosts $unpriced,
    ) {}

    /**
     * Why a PDF cannot be made, or null when it can.
     */
    public function obstacle(Report $report, ReportVersion $version, Project $project, ReportFilter $filter): ?string
    {
        $gap = $version === ReportVersion::External ? $report->gap($project, $filter) : null;
        $rows = $report->countRows($version, $project, $filter);

        return match (true) {
            $gap !== null => $gap,
            $rows === 0 => 'Tidak ada catatan pada periode ini.',
            $rows > self::MAX_ROWS => 'Terlalu banyak baris untuk satu PDF. Perpendek periodenya'.($report->hasCategories() ? ' atau pilih satu kategori.' : '.'),
            // A client must never receive a report from which a part is silently missing.
            $version === ReportVersion::External && $this->countUnpriced($report, $project, $filter) !== [] => 'Masih ada biaya tanpa harga klien. Hitung harganya dulu.',
            default => null,
        };
    }

    public function ensurePossible(Report $report, ReportVersion $version, Project $project, ReportFilter $filter): void
    {
        $obstacle = $this->obstacle($report, $version, $project, $filter);

        if ($obstacle !== null) {
            throw new BusinessRuleViolation($obstacle);
        }
    }

    public function fitsInSheet(Report $report, Project $project, ReportFilter $filter): bool
    {
        $rows = $report->countSheetRows($project, $filter);

        return $rows > 0 && $rows <= self::MAX_SHEET_ROWS;
    }

    /**
     * @return array<string, int> number of costs without a client price per module, for modules that have any
     */
    public function countUnpriced(Report $report, Project $project, ReportFilter $filter): array
    {
        return $report->pricedModules() === [] ? [] : $this->unpriced->count($project, $report->pricedModules(), $filter);
    }

    /**
     * @param  string|null  $number  of an external report that is being issued. Without it, that report is a preview.
     */
    public function print(User $reader, Report $report, ReportVersion $version, Project $project, ReportFilter $filter, ?string $number = null, ?string $replaces = null): string
    {
        $this->ensurePossible($report, $version, $project, $filter);
        $content = $version === ReportVersion::Internal
            ? $report->internal($reader, $project, $filter)
            : $report->external($project, $filter);
        // Once more, because someone may have recorded a cost without a price while the rows were being read.
        $this->ensurePossible($report, $version, $project, $filter);

        $mark = match (true) {
            $version === ReportVersion::Internal => self::INTERNAL_MARK,
            $number === null => self::PREVIEW_MARK,
            default => null,
        };

        return $this->pdf->render($content->view, [
            ...$content->data,
            'title' => $report->title(),
            'company' => $this->company,
            'project' => $project->loadMissing('client'),
            'filter' => $filter,
            'category' => $filter->categoryId === null ? null : ItemCategory::query()->find($filter->categoryId)?->name,
            'mark' => $mark,
            'number' => $number,
            'replaces' => $replaces,
        ], $content->isLandscape, $mark ?? "{$number}, {$project->name}", $mark !== null);
    }

    public function fileName(Report $report, ReportVersion $version, Project $project, ReportFilter $filter, string $extension = 'pdf'): string
    {
        return implode('_', array_filter([
            $version->filePrefix(),
            $version === ReportVersion::External ? 'PRATINJAU' : '',
            Str::slug($report->title()),
            Str::upper(Str::slug($project->code)),
            $filter->from->format('Y-m-d'),
            $filter->until->format('Y-m-d'),
        ])).".{$extension}";
    }

    public function issuedFileName(Report $report, string $number): string
    {
        return ReportVersion::External->filePrefix().'_'.Str::upper(Str::slug(str_replace('/', '-', $number))).'_'.Str::slug($report->title()).'.pdf';
    }
}
