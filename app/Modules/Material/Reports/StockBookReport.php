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
use App\Modules\Inventory\Contracts\MovementType;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Material\Queries\ExternalLedger;
use App\Modules\Material\Queries\InternalLedger;

/**
 * Buku Material on paper.
 */
final class StockBookReport extends Report
{
    public const KEY = 'buku-material';

    public function __construct(
        private readonly InternalLedger $internal,
        private readonly ExternalLedger $external,
        private readonly WarehouseDirectory $warehouses,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return 'Buku Material';
    }

    public function description(): string
    {
        return 'Barang masuk, barang keluar, dan sisa stok gudang proyek.';
    }

    public function summary(ReportVersion $version): string
    {
        return match ($version) {
            ReportVersion::Internal => 'Volume, bukti, vendor, dan nilai stok',
            ReportVersion::External => 'Volume dan tanggal saja, tanpa vendor dan harga',
        };
    }

    protected function permissions(ReportVersion $version): array
    {
        return $version === ReportVersion::Internal ? ['inventory.view', 'inventory.export'] : ['inventory.view'];
    }

    public function confidentiality(): DocumentConfidentiality
    {
        return DocumentConfidentiality::ProjectTeam;
    }

    public function countRows(ReportVersion $version, Project $project, ReportFilter $filter): int
    {
        return $this->external->rows($project, $filter)->count();
    }

    /**
     * A warehouse officer prints the book too, but only those who may see internal prices get the values.
     */
    public function internal(User $reader, Project $project, ReportFilter $filter): ReportContent
    {
        return new ReportContent('material::pdf.stock-book-internal', [
            'rows' => $this->internal->rows($project, $filter)->get(),
            'showsValues' => $reader->can('internal-prices.view', $project),
        ], isLandscape: true);
    }

    public function external(Project $project, ReportFilter $filter): ReportContent
    {
        return new ReportContent('material::pdf.stock-book-external', ['rows' => $this->external->rows($project, $filter)->get()]);
    }

    public function sheet(User $reader, Project $project, ReportFilter $filter): ReportSheet
    {
        $names = collect($this->warehouses->ofProject($project))->mapWithKeys(fn (int $id): array => [$id => $this->warehouses->name($id)]);

        return new ReportSheet([
            SheetColumn::text('Nama barang', 'item_name', 34),
            SheetColumn::text('Kode', 'item_code', 12),
            SheetColumn::date('Tanggal masuk', 'date_in'),
            SheetColumn::quantity('Jumlah masuk', 'quantity_in'),
            SheetColumn::date('Tanggal keluar', 'date_out'),
            SheetColumn::quantity('Jumlah keluar', 'quantity_out'),
            SheetColumn::quantity('Sisa stok', 'remaining'),
            SheetColumn::text('Satuan', 'unit_symbol', 10),
            SheetColumn::text('Jenis', 'type', 16),
            SheetColumn::text('Bukti', 'reference_number', 26),
            SheetColumn::text('Vendor', 'vendor_name', 24),
            SheetColumn::text('Keterangan', 'description', 34),
            SheetColumn::text('Gudang', 'warehouse', 20),
            ...$reader->can('internal-prices.view', $project)
                ? [SheetColumn::money('Nilai barang', 'value'), SheetColumn::money('Nilai sisa stok', 'remaining_value')]
                : [],
        ], $this->internal->rows($project, $filter)->cursor()->map(fn (object $row): array => [
            ...(array) $row,
            'date_in' => (float) $row->quantity_in > 0 ? $row->occurred_on : null,
            'date_out' => (float) $row->quantity_out > 0 ? $row->occurred_on : null,
            'quantity_in' => (float) $row->quantity_in > 0 ? $row->quantity_in : null,
            'quantity_out' => (float) $row->quantity_out > 0 ? $row->quantity_out : null,
            'type' => MovementType::from($row->type)->label(),
            'warehouse' => $names[$row->warehouse_id],
        ]));
    }
}
