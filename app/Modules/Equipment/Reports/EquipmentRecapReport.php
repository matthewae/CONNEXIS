<?php

namespace App\Modules\Equipment\Reports;

use App\Core\Documents\DocumentConfidentiality;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\Report;
use App\Core\Reporting\ReportContent;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportSheet;
use App\Core\Reporting\ReportVersion;
use App\Core\Reporting\SheetColumn;
use App\Models\User;
use App\Modules\Equipment\Actions\UsageCosts;
use App\Modules\Equipment\CostLabel;
use App\Modules\Equipment\EquipmentAccess;
use App\Modules\Equipment\EquipmentModule;
use App\Modules\Equipment\Queries\ClientEquipment;
use App\Modules\Equipment\Queries\EquipmentCosts;
use App\Modules\Equipment\Queries\RentalProposals;
use App\Modules\Equipment\Queries\UnitRecap;
use App\Modules\Equipment\RentalProposal;
use Illuminate\Database\Eloquent\Builder;

/**
 * Equipment that worked in a period, with costs for the company or with prices for the client.
 */
final class EquipmentRecapReport extends Report
{
    public const KEY = 'rekap-alat';

    public function __construct(
        private readonly EquipmentCosts $costs,
        private readonly UnitRecap $units,
        private readonly ClientEquipment $client,
        private readonly RentalProposals $proposals,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return 'Rekap alat';
    }

    public function description(): string
    {
        return 'Pemakaian alat dan biayanya. Biaya sewa masuk pada tanggal terakhir periode yang dicatat.';
    }

    public function summary(ReportVersion $version): string
    {
        return match ($version) {
            ReportVersion::Internal => 'Biaya, harga klien, selisih, dan hari kerja setiap unit dengan kepemilikannya',
            ReportVersion::External => 'Hari dan jam pakai dengan harga klien, tanpa biaya, pemilik, dan hari menganggur',
        };
    }

    protected function permissions(ReportVersion $version): array
    {
        return $version === ReportVersion::Internal
            ? [EquipmentAccess::EXPORT, EquipmentAccess::SEE_PRICES, 'client-prices.view']
            : ['client-prices.view'];
    }

    public function confidentiality(): DocumentConfidentiality
    {
        return DocumentConfidentiality::ClientPrices;
    }

    public function pricedModule(): string
    {
        return EquipmentModule::KEY;
    }

    /**
     * For the client, costs without a price count as well. They block the report instead of being left out.
     */
    public function countRows(ReportVersion $version, Project $project, ReportFilter $filter): int
    {
        return $this->costs->rows($project, $filter)->getCountForPagination() + ($version === ReportVersion::Internal
            ? $this->units->count($project, $filter)
            : $this->client->usage($project, $filter)->getCountForPagination());
    }

    public function countSheetRows(Project $project, ReportFilter $filter): int
    {
        return $this->costs->entries($project, $filter)->count();
    }

    /**
     * Days without a rate and rent that nobody recorded have no cost yet, so no client price either.
     */
    public function gap(Project $project, ReportFilter $filter): ?string
    {
        $days = $this->countDaysWithoutRate($project, $filter);
        $rent = $this->proposals->dueIn($project, $filter);

        return match (true) {
            $days > 0 => "Ada {$days} hari pakai alat yang belum punya tarif internal. Atur tarifnya dulu di Daftar alat.",
            $rent !== [] => "Biaya sewa {$rent[0]->line->item->name} belum dicatat untuk periode ini. Catat dulu di {$rent[0]->line->rental->number}.",
            default => null,
        };
    }

    public function internal(User $reader, Project $project, ReportFilter $filter): ReportContent
    {
        return new ReportContent('equipment::pdf.recap-internal', [
            'costs' => $this->costs->rows($project, $filter)->get()->map(fn (object $row): array => [...(array) $row, ...CostLabel::split($row->label)]),
            'units' => $this->units->rows($project, $filter),
            'daysWithoutRate' => $this->countDaysWithoutRate($project, $filter),
            'unrecorded' => array_map(fn (RentalProposal $proposal): string => "{$proposal->line->item->name} ({$proposal->line->rental->number})", $this->proposals->dueIn($project, $filter)),
        ], isLandscape: true);
    }

    public function external(Project $project, ReportFilter $filter): ReportContent
    {
        return new ReportContent('equipment::pdf.recap-external', [
            'usage' => $this->client->usage($project, $filter)->get(),
            'prices' => $this->client->prices($project, $filter)->get()->map(fn (object $row): array => [...(array) $row, ...CostLabel::split($row->label)]),
        ]);
    }

    public function sheet(User $reader, Project $project, ReportFilter $filter): ReportSheet
    {
        return new ReportSheet([
            SheetColumn::date('Tanggal', 'occurred_on'),
            SheetColumn::text('Alat', 'name', 34),
            SheetColumn::text('Kode barang', 'item_code', 12),
            SheetColumn::text('Asal biaya', 'origin', 18),
            SheetColumn::text('Unit atau sewa', 'reference', 26),
            SheetColumn::text('Vendor', 'vendor_name', 24),
            SheetColumn::quantity('Volume', 'quantity'),
            SheetColumn::text('Satuan', 'unit', 10),
            SheetColumn::money('Biaya satuan', 'unit_cost'),
            SheetColumn::money('Biaya', 'total_cost'),
            SheetColumn::money('Harga klien satuan', 'unit_price'),
            SheetColumn::money('Harga klien', 'total_price'),
            SheetColumn::money('Selisih', 'difference'),
        ], $this->costs->entries($project, $filter)->cursor()->map(fn (object $row): array => [
            ...(array) $row,
            ...CostLabel::split($row->label),
            'origin' => $row->source_type === 'equipment_usage' ? 'Alat sendiri' : 'Sewa',
            'reference' => $row->unit_code ?? $row->rental_number,
            'difference' => $row->total_price === null ? null : (float) $row->total_price - (float) $row->total_cost,
        ]));
    }

    private function countDaysWithoutRate(Project $project, ReportFilter $filter): int
    {
        return UsageCosts::missing()
            ->whereBelongsTo($project)
            ->whereHas('unit.item', fn (Builder $items) => $filter->amongItems($items))
            ->whereDate('used_on', '>=', $filter->from)
            ->whereDate('used_on', '<=', $filter->until)
            ->count();
    }
}
