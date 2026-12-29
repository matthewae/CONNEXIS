<?php

namespace App\Core\Costing;

use App\Core\Documents\DocumentConfidentiality;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\Report;
use App\Core\Reporting\ReportContent;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportSheet;
use App\Core\Reporting\ReportVersion;
use App\Core\Reporting\SheetColumn;
use App\Models\User;

/**
 * Everything a project cost in a period, from all modules together, with costs for the company or with
 * prices for the client.
 */
final class ProjectCostReport extends Report
{
    public const KEY = 'rekap-biaya';

    /** The recap shows wages per position, so whoever may see purchase prices does not get it along. */
    public const PERMISSION = 'project-costs.view';

    public function __construct(
        private readonly ProjectCosts $costs,
        private readonly ClientCharges $charges,
        private readonly CostSections $sections,
        private readonly CostSources $sources,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return 'Rekap biaya proyek';
    }

    public function description(): string
    {
        return 'Semua bidang dalam satu laporan: jumlah per bidang, lalu rinciannya.';
    }

    public function summary(ReportVersion $version): string
    {
        return match ($version) {
            ReportVersion::Internal => 'Biaya, harga klien, dan selisih per bidang, termasuk biaya yang ditanggung perusahaan',
            ReportVersion::External => 'Volume dan harga klien per bidang, tanpa biaya, upah, dan margin',
        };
    }

    protected function permissions(ReportVersion $version): array
    {
        return $version === ReportVersion::Internal
            ? [self::PERMISSION, 'internal-prices.view', 'client-prices.view']
            : ['client-prices.view'];
    }

    public function confidentiality(): DocumentConfidentiality
    {
        return DocumentConfidentiality::ClientPrices;
    }

    /**
     * Wages belong to no item, so a part of the catalog would silently leave them out.
     */
    public function hasCategories(): bool
    {
        return false;
    }

    public function hasSearch(): bool
    {
        return false;
    }

    public function pricedModules(): array
    {
        return $this->sources->keys();
    }

    public function gap(Project $project, ReportFilter $filter): ?string
    {
        return implode(' ', $this->sources->gaps($project, $filter)) ?: null;
    }

    /**
     * For the client, costs without a price count as well. They block the report instead of being left out.
     */
    public function countRows(ReportVersion $version, Project $project, ReportFilter $filter): int
    {
        $rows = $this->costs->rows($project, $filter);

        return ($version === ReportVersion::Internal ? $rows : $rows->where('cost_entries.is_chargeable', true))->getCountForPagination();
    }

    public function countSheetRows(Project $project, ReportFilter $filter): int
    {
        return $this->costs->entries([$project->id], $filter)->count();
    }

    public function internal(User $reader, Project $project, ReportFilter $filter): ReportContent
    {
        $sections = $this->sections->of($this->costs->rows($project, $filter)->get());

        return new ReportContent('pdf.project-costs-internal', [
            'sections' => array_map(fn (string $module): array => [
                'name' => $this->sources->nameOf($module),
                'rows' => $sections[$module],
                'totals' => CostTotals::of($sections[$module]),
            ], array_keys($sections)),
            'totals' => CostTotals::of(array_merge(...array_values(array_map(fn ($rows): array => $rows->all(), $sections)))),
            'timings' => $this->sources->timingsOf(array_keys($sections)),
            'gaps' => $this->sources->gaps($project, $filter),
        ], isLandscape: true);
    }

    public function external(Project $project, ReportFilter $filter): ReportContent
    {
        $sections = $this->sections->of($this->charges->rows($project, $filter)->get());

        return new ReportContent('pdf.project-costs-external', [
            'sections' => array_map(fn (string $module): array => [
                'name' => $this->sources->nameOf($module),
                'rows' => $sections[$module],
            ], array_keys($sections)),
            'timings' => $this->sources->timingsOf(array_keys($sections)),
        ]);
    }

    public function sheet(User $reader, Project $project, ReportFilter $filter): ReportSheet
    {
        return new ReportSheet($this->columns(), $this->entries([$project->id], $filter));
    }

    /**
     * @return list<SheetColumn>
     */
    public function columns(): array
    {
        return [
            SheetColumn::date('Tanggal', 'occurred_on'),
            SheetColumn::text('Bidang', 'module_name', 14),
            SheetColumn::text('Uraian', 'name', 36),
            SheetColumn::text('Kode', 'item_code', 12),
            SheetColumn::quantity('Volume', 'quantity'),
            SheetColumn::text('Satuan', 'unit', 14),
            SheetColumn::money('Biaya satuan', 'unit_cost'),
            SheetColumn::money('Biaya', 'total_cost'),
            SheetColumn::money('Harga klien satuan', 'unit_price'),
            SheetColumn::money('Harga klien', 'total_price'),
            SheetColumn::money('Selisih', 'difference'),
            SheetColumn::text('Ditanggung', 'carried_by', 14),
        ];
    }

    /**
     * @param  list<int>  $projectIds
     * @return iterable<int, array<string, mixed>>
     */
    public function entries(array $projectIds, ReportFilter $filter): iterable
    {
        return $this->costs->entries($projectIds, $filter)->cursor()->map(fn (object $row): array => [
            ...(array) $row,
            ...$this->sources->labelOf($row->module, $row->description, $row->item_name, $row->unit_symbol),
            'module_name' => $this->sources->nameOf($row->module),
            'difference' => $row->total_price === null ? null : (float) $row->total_price - (float) $row->total_cost,
            'carried_by' => $row->is_chargeable ? 'Klien' : 'Perusahaan',
        ]);
    }
}
