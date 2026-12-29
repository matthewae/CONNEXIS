<?php

namespace App\Modules\Logistics\Reports;

use App\Core\Costing\CostLabel;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\Report;
use App\Core\Reporting\ReportContent;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportSheet;
use App\Core\Reporting\ReportVersion;
use App\Core\Reporting\SheetColumn;
use App\Models\User;
use App\Modules\Logistics\LogisticsAccess;
use App\Modules\Logistics\LogisticsCostSource;
use App\Modules\Logistics\LogisticsModule;
use App\Modules\Logistics\Models\TransportLine;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\Queries\ClientTransport;
use App\Modules\Logistics\Queries\TransportCosts;

/**
 * Transport that was completed in a period, with rates and payments for the company or with prices for
 * the client. Margins are not in it, so the logistics officer may print it: they are in the project costs.
 */
final class TransportRecapReport extends Report
{
    public const KEY = 'rekap-angkutan';

    public function __construct(
        private readonly TransportCosts $costs,
        private readonly ClientTransport $client,
        private readonly LogisticsCostSource $source,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return 'Rekap angkutan';
    }

    public function description(): string
    {
        return 'Angkutan yang selesai pada periode ini, menurut volume aktualnya.';
    }

    public function summary(ReportVersion $version): string
    {
        return match ($version) {
            ReportVersion::Internal => 'Volume, tarif, biaya, dan pembayaran setiap order dengan pelaksananya',
            ReportVersion::External => 'Volume dan harga klien, tanpa tarif, pelaksana, dan asal angkutan',
        };
    }

    protected function permissions(ReportVersion $version): array
    {
        return $version === ReportVersion::Internal
            ? [LogisticsAccess::EXPORT, LogisticsAccess::SEE_RATES]
            : [LogisticsAccess::VIEW, 'client-prices.view'];
    }

    public function confidentiality(): DocumentConfidentiality
    {
        return DocumentConfidentiality::ClientPrices;
    }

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
        return [LogisticsModule::KEY];
    }

    public function countRows(ReportVersion $version, Project $project, ReportFilter $filter): int
    {
        return $version === ReportVersion::Internal
            ? $this->costs->orders($project, $filter)->count() + $this->costs->payments($project, $filter)->count()
            : $this->client->loads($project, $filter)->getCountForPagination() + $this->client->prices($project, $filter)->getCountForPagination();
    }

    public function countSheetRows(Project $project, ReportFilter $filter): int
    {
        return TransportLine::query()->whereIn('transport_order_id', $this->costs->orders($project, $filter)->reorder()->select('id'))->count();
    }

    public function gap(Project $project, ReportFilter $filter): ?string
    {
        return $this->source->gaps($project, $filter)[0] ?? null;
    }

    public function internal(User $reader, Project $project, ReportFilter $filter): ReportContent
    {
        return new ReportContent('logistics::pdf.recap-internal', [
            'orders' => $this->costs->orders($project, $filter)->withPaid()->with('type', 'vendor', 'lines.unit')->get(),
            'payments' => $this->costs->payments($project, $filter)->with('order.vendor')->get(),
            'gap' => $this->gap($project, $filter),
        ], isLandscape: true);
    }

    public function external(Project $project, ReportFilter $filter): ReportContent
    {
        return new ReportContent('logistics::pdf.recap-external', [
            'loads' => $this->client->loads($project, $filter)->get(),
            'prices' => $this->client->prices($project, $filter)->get()->map(fn (object $row): array => [...(array) $row, ...CostLabel::split($row->label)]),
        ]);
    }

    /**
     * One row per load. What was paid belongs to the whole order, so it is only on the first row of it.
     */
    public function sheet(User $reader, Project $project, ReportFilter $filter): ReportSheet
    {
        return new ReportSheet([
            SheetColumn::date('Selesai diangkut', 'completed_on'),
            SheetColumn::text('Order', 'number', 26),
            SheetColumn::text('Jenis angkutan', 'type', 18),
            SheetColumn::text('Dari', 'origin', 26),
            SheetColumn::text('Ke', 'destination', 26),
            SheetColumn::text('Pelaksana', 'carrier', 24),
            SheetColumn::text('Kendaraan', 'vehicle_number', 16),
            SheetColumn::text('Penanggung jawab', 'responsible_name', 20),
            SheetColumn::text('Nomor PO', 'purchase_order_reference', 20),
            SheetColumn::text('Muatan', 'description', 26),
            SheetColumn::quantity('Rencana', 'planned_quantity'),
            SheetColumn::quantity('Aktual', 'actual_quantity'),
            SheetColumn::text('Satuan', 'unit', 10),
            SheetColumn::money('Tarif', 'rate'),
            SheetColumn::money('Biaya', 'total'),
            SheetColumn::money('Dibayar untuk order ini', 'paid'),
            SheetColumn::money('Sisa order ini', 'unpaid'),
        ], $this->costs->orders($project, $filter)->withPaid()->with('type', 'vendor', 'lines.unit')->lazy(500)->flatMap($this->sheetRows(...)));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sheetRows(TransportOrder $order): array
    {
        return array_values($order->lines->values()->map(fn (TransportLine $line, int $index): array => [
            'completed_on' => $order->completed_on?->toDateString(),
            'number' => $order->number,
            'type' => $order->type->name,
            'origin' => $order->origin,
            'destination' => $order->destination,
            'carrier' => $order->carrier(),
            'vehicle_number' => $order->vehicle_number,
            'responsible_name' => $order->responsible_name,
            'purchase_order_reference' => $order->purchase_order_reference,
            'description' => $line->description,
            'planned_quantity' => $line->planned_quantity,
            'actual_quantity' => $line->actual_quantity,
            'unit' => $line->unit->symbol,
            'rate' => $line->rate,
            'total' => $line->total,
            'paid' => $index === 0 ? (string) $order->paid() : null,
            'unpaid' => $index === 0 ? (string) $order->unpaid() : null,
        ])->all());
    }
}
