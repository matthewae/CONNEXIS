<?php

namespace App\Modules\Material\Reports;

use App\Core\Documents\DocumentConfidentiality;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\Report;
use App\Core\Reporting\ReportContent;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportSheet;
use App\Core\Reporting\ReportVersion;
use App\Core\Reporting\SheetColumn;
use App\Models\User;
use App\Modules\Material\Queries\ExternalUsage;
use App\Modules\Material\Queries\InternalUsage;

/**
 * Material that was used in a period, with costs for the company or with prices for the client.
 */
final class MaterialUsageReport extends Report
{
    public function __construct(
        private readonly InternalUsage $internal,
        private readonly ExternalUsage $external,
    ) {}

    public function key(): string
    {
        return 'pemakaian-material';
    }

    public function title(): string
    {
        return 'Rekap pemakaian material';
    }

    public function description(): string
    {
        return 'Barang yang dipakai di proyek, dikurangi yang kembali ke gudang.';
    }

    public function summary(ReportVersion $version): string
    {
        return match ($version) {
            ReportVersion::Internal => 'Volume, biaya, harga klien, dan selisihnya',
            ReportVersion::External => 'Volume dan harga klien, tanpa biaya dan margin',
        };
    }

    protected function permissions(ReportVersion $version): array
    {
        return $version === ReportVersion::Internal
            ? ['inventory.export', 'internal-prices.view', 'client-prices.view']
            : ['client-prices.view'];
    }

    public function confidentiality(): DocumentConfidentiality
    {
        return DocumentConfidentiality::ClientPrices;
    }

    public function pricedModules(): array
    {
        return [InternalUsage::MODULE];
    }

    /**
     * For the client, costs without a price count as well. They block the report instead of being left out.
     */
    public function countRows(ReportVersion $version, Project $project, ReportFilter $filter): int
    {
        return $version === ReportVersion::Internal
            ? $this->internal->rows($project, $filter)->getCountForPagination()
            : $this->internal->chargeable($project, $filter)->getCountForPagination();
    }

    public function countSheetRows(Project $project, ReportFilter $filter): int
    {
        return $this->internal->entries($project, $filter)->count();
    }

    public function internal(User $reader, Project $project, ReportFilter $filter): ReportContent
    {
        [$charged, $carried] = $this->internal->rows($project, $filter)->get()->partition(fn (object $row): bool => (bool) $row->is_chargeable);

        return new ReportContent('material::pdf.usage-internal', ['charged' => $charged, 'carried' => $carried], isLandscape: true);
    }

    public function external(Project $project, ReportFilter $filter): ReportContent
    {
        return new ReportContent('material::pdf.usage-external', ['rows' => $this->external->rows($project, $filter)->get()]);
    }

    public function sheet(User $reader, Project $project, ReportFilter $filter): ReportSheet
    {
        return new ReportSheet([
            SheetColumn::date('Tanggal', 'occurred_on'),
            SheetColumn::text('Nama barang', 'item_name', 34),
            SheetColumn::text('Kode', 'item_code', 12),
            SheetColumn::quantity('Volume', 'quantity'),
            SheetColumn::text('Satuan', 'unit_symbol', 10),
            SheetColumn::money('Biaya satuan', 'unit_cost'),
            SheetColumn::money('Biaya', 'total_cost'),
            SheetColumn::money('Harga klien satuan', 'unit_price'),
            SheetColumn::money('Harga klien', 'total_price'),
            SheetColumn::money('Selisih', 'difference'),
            SheetColumn::text('Ditanggung', 'carried_by', 14),
        ], $this->internal->entries($project, $filter)->cursor()->map(fn (object $row): array => [
            ...(array) $row,
            'difference' => $row->total_price === null ? null : (float) $row->total_price - (float) $row->total_cost,
            'carried_by' => $row->is_chargeable ? 'Klien' : 'Perusahaan',
        ]));
    }
}
