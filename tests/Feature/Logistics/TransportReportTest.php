<?php

namespace Tests\Feature\Logistics;

use App\Core\Access\DefaultRole;
use App\Core\Catalog\Models\Vendor;
use App\Core\Costing\ProjectCostReport;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportVersion;
use App\Models\User;
use App\Modules\Logistics\Actions\CompleteOrder;
use App\Modules\Logistics\Actions\SettleOrder;
use App\Modules\Logistics\Database\Factories\TransportOrderFactory;
use App\Modules\Logistics\LogisticsModule;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\PaymentMethod;
use App\Modules\Logistics\Reports\TransportRecapReport;
use App\Modules\Logistics\TransportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\ReadsPdf;
use Tests\TestCase;

/**
 * In June, a vendor moved nine of ten trips of soil and 7,5 m³ of sand, and was paid a part of it.
 */
class TransportReportTest extends TestCase
{
    use ReadsPdf;

    private const JUNE = ['dari' => '2026-06-01', 'sampai' => '2026-06-30'];

    private Project $project;

    private User $finance;

    private User $supervisor;

    private TransportOrder $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-20 10:00');
        PricingRule::query()->create(['module' => LogisticsModule::KEY, 'method' => PricingMethod::Percentage, 'value' => '10', 'effective_from' => '2026-01-01']);
        $this->project = Project::factory()->withModules()->create(['name' => 'Ruko Melati']);
        $this->finance = $this->userWithRole(DefaultRole::FinanceOfficer);
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->order = $this->approved('2026-06-15')->withLine()->withLine('Pasir urug', '8', '200000', 'm³')->create([
            'vendor_id' => Vendor::factory()->create(['name' => 'Vendor Rahasia'])->id,
            'origin' => 'Gudang Rahasia',
            'destination' => 'Lahan Rahasia',
        ]);
    }

    private function approved(string $on): TransportOrderFactory
    {
        return TransportOrder::factory()->for($this->project)->status(TransportStatus::Approved)->state(['transported_on' => $on]);
    }

    private function complete(TransportOrder $order, string $on, string ...$quantities): void
    {
        app(CompleteOrder::class)->handle($this->supervisor, $order, Carbon::parse($on), array_combine($order->lines()->pluck('id')->all(), $quantities), 'B 9123 RHS', 'Catatan rahasia');
    }

    private function pay(string $amount, string $on): void
    {
        app(SettleOrder::class)->pay($this->finance, $this->order, $amount, Carbon::parse($on), PaymentMethod::Transfer, 'Uang muka rahasia');
    }

    private function filter(): ReportFilter
    {
        return new ReportFilter(CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-30'));
    }

    private function pdf(string $report, string $version, ?User $user = null): string
    {
        return $this->textOf((string) $this->actingAs($user ?? $this->finance)
            ->get(route('projects.reports.pdf', [$this->project, $report, $version, ...self::JUNE]))->assertOk()->getContent());
    }

    public function test_both_versions_show_the_same_volumes_and_only_one_shows_rates_carriers_and_payments(): void
    {
        $this->pay('1000000', '2026-06-14');
        $this->complete($this->order, '2026-06-16', '9', '7.5');

        $internal = $this->pdf('rekap-angkutan', 'internal');
        $external = $this->pdf('rekap-angkutan', 'eksternal');

        foreach (['Buang tanah', 'Tanah galian', '9 rit', 'Pasir urug', '7,5 m³'] as $shared) {
            $this->assertStringContainsString($shared, $internal);
            $this->assertStringContainsString($shared, $external);
        }

        // 9 x 400.000 + 7,5 x 200.000 = 5.100.000, of which 1.000.000 was paid.
        foreach (['Rp400.000', 'Rp5.100.000', 'Rp1.000.000', 'Rp4.100.000', 'Vendor Rahasia', 'Gudang Rahasia', 'Uang muka rahasia'] as $secret) {
            $this->assertStringContainsString($secret, $internal);
        }

        foreach (['Rp440.000', 'Rp3.960.000', 'Rp220.000', 'Rp1.650.000', 'Rp5.610.000'] as $price) {
            $this->assertStringContainsString($price, $external);
            $this->assertStringNotContainsString($price, $internal);
        }

        $this->assertLacks(['rahasia', 'RHS', 'tarif', 'biaya', 'dibayar', 'margin', 'Rp400.000', 'Rp200.000', 'Rp5.100.000', $this->order->number], $external);
    }

    public function test_the_external_version_never_even_asks_for_rates_carriers_or_payments(): void
    {
        $queries = '';
        DB::listen(function ($query) use (&$queries): void {
            $queries .= $query->sql."\n";
        });

        app(TransportRecapReport::class)->external($this->project, $this->filter());

        $this->assertStringContainsString('charge_entries', $queries);
        $this->assertLacks(['cost', 'charge_calculations', 'pricing_rules', 'vendor', 'payment', 'rate', 'origin', 'destination', 'vehicle', 'estimated', 'actual_total'], $queries);
    }

    public function test_a_client_never_receives_a_recap_from_which_a_transport_is_missing(): void
    {
        $obstacle = fn (): ?string => app(ReportPrinter::class)->obstacle(app(TransportRecapReport::class), ReportVersion::External, $this->project, $this->filter());
        $this->assertStringContainsString("Volume angkutan {$this->order->number} belum dicatat", (string) $obstacle());
        $this->assertStringContainsString($this->order->number, (string) app(ProjectCostReport::class)->gap($this->project, $this->filter()));

        $this->approved('2026-06-25')->withLine()->create();
        $second = $this->approved('2026-06-18')->withLine()->create();
        $this->assertStringContainsString('Volume 2 order angkutan belum dicatat', (string) $obstacle());

        $this->complete($this->order, '2026-06-16', '9', '7.5');
        $this->complete($second, '2026-06-18', '10');
        $this->assertNull($obstacle());
    }

    public function test_transport_counts_in_the_recap_of_all_costs(): void
    {
        $this->complete($this->order, '2026-06-16', '9', '7.5');

        $internal = $this->pdf('rekap-biaya', 'internal');
        $external = $this->pdf('rekap-biaya', 'eksternal');

        $this->assertStringContainsString('Rp5.100.000', $internal);
        $this->assertStringContainsString('Rp510.000', $internal);
        $this->assertStringContainsString('Rp5.610.000', $external);
        $this->assertLacks(['Rp5.100.000', 'Rp510.000', 'rahasia'], $external);
    }

    public function test_a_corrected_quantity_leaves_no_trace_for_the_client(): void
    {
        $this->complete($this->order, '2026-06-16', '10', '8');
        app(CompleteOrder::class)->reopen($this->finance, $this->order, 'Salah hitung');
        $this->complete($this->order, '2026-06-17', '9', '0');

        $external = $this->pdf('rekap-angkutan', 'eksternal');

        $this->assertStringContainsString('Rp3.960.000', $external);
        $this->assertLacks(['Pasir urug', 'Batal', '10 rit'], $external);
    }

    public function test_the_logistics_officer_prints_rates_but_never_client_prices(): void
    {
        $officer = $this->memberOf($this->project, DefaultRole::LogisticsOfficer);
        $this->complete($this->order, '2026-06-16', '9', '7.5');

        $this->assertStringContainsString('Rp5.100.000', $this->pdf('rekap-angkutan', 'internal', $officer));
        $this->actingAs($officer)->get(route('projects.reports.pdf', [$this->project, 'rekap-angkutan', 'eksternal', ...self::JUNE]))->assertNotFound();
        $this->actingAs($officer)->get(route('projects.reports.pdf', [$this->project, 'rekap-biaya', 'internal', ...self::JUNE]))->assertNotFound();
        $this->actingAs($this->supervisor)->get(route('projects.reports.pdf', [$this->project, 'rekap-angkutan', 'internal', ...self::JUNE]))->assertNotFound();
    }

    public function test_excel_has_a_row_per_load_and_counts_payments_once(): void
    {
        $this->pay('1000000', '2026-06-14');
        $this->complete($this->order, '2026-06-16', '9', '7.5');

        $response = $this->actingAs($this->finance)->get(route('projects.reports.sheet', [$this->project, 'rekap-angkutan', ...self::JUNE]))->assertOk();
        $rows = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(formatData: false);
        $loads = array_values(array_filter($rows, fn (array $row): bool => is_numeric($row[0]) && $row[1] === $this->order->number));

        $this->assertSame(['Tanah galian', 'Pasir urug'], array_column($loads, 9));
        $this->assertEquals([[9, 400000, 3600000, 1000000, 4100000], [7.5, 200000, 1500000, null, null]], array_map(
            fn (array $row): array => [$row[11], $row[13], $row[14], $row[15], $row[16]],
            $loads,
        ));
    }
}
