<?php

namespace Tests\Feature\Equipment;

use App\Core\Access\DefaultRole;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Vendor;
use App\Core\Costing\ProjectCostReport;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportVersion;
use App\Models\User;
use App\Modules\Equipment\Actions\ChargeRental;
use App\Modules\Equipment\Actions\ReceiveRental;
use App\Modules\Equipment\Actions\RecordUsage;
use App\Modules\Equipment\Actions\SetEquipmentRate;
use App\Modules\Equipment\EquipmentModule;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Queries\RentalProposals;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\RentalStatus;
use App\Modules\Equipment\Reports\EquipmentRecapReport;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Equipment\UsageChange;
use App\Modules\Equipment\UsageEntry;
use App\Modules\Equipment\UsageState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\ReadsPdf;
use Tests\TestCase;

/**
 * In June, a mixer of the company worked 1.5 days, and an excavator from a vendor was there for ten days.
 */
class ReportTest extends TestCase
{
    use ReadsPdf;

    private const JUNE = ['dari' => '2026-06-01', 'sampai' => '2026-06-30'];

    private Project $project;

    private User $supervisor;

    private User $finance;

    private Item $mixer;

    private EquipmentUnit $owned;

    private EquipmentRental $rental;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-20 10:00');
        PricingRule::query()->create(['module' => EquipmentModule::KEY, 'method' => PricingMethod::Percentage, 'value' => '10', 'effective_from' => '2026-01-01']);
        $this->project = Project::factory()->withModules()->create(['name' => 'Ruko Melati']);
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->finance = $this->userWithRole(DefaultRole::FinanceOfficer);
        $this->mixer = Item::factory()->create(['name' => 'Molen beton', 'tracking' => ItemTracking::Unit]);
        $this->owned = EquipmentUnit::factory()->in($this->project, Carbon::parse('2026-06-16'))->create(['item_id' => $this->mixer->id, 'notes' => 'Catatan rahasia']);

        $excavator = Item::factory()->create(['name' => 'Ekskavator PC200', 'tracking' => ItemTracking::Unit]);
        $this->rental = EquipmentRental::factory()->for($this->project)->status(RentalStatus::Approved)->withLine($excavator, 1, '1900000')
            ->create(['vendor_id' => Vendor::factory()->create(['name' => 'Vendor Rahasia'])->id, 'starts_on' => '2026-06-11', 'ends_on' => '2026-07-10', 'mobilization_cost' => '3000000']);
        app(ReceiveRental::class)->handle($this->supervisor, $this->rental, ['moved_on' => Carbon::parse('2026-06-11'), 'handed_by' => null, 'received_by' => 'Pengawas', 'notes' => null], [
            ['line_id' => $this->rental->items()->sole()->id, 'serial_number' => null, 'condition' => UnitCondition::Good],
        ]);

        $this->use($this->owned, '2026-06-17', new UsageEntry(UsageState::Used, '7'));
        $this->use($this->owned, '2026-06-18', new UsageEntry(UsageState::HalfDay, '3.5'));
        $this->use($this->owned, '2026-06-19', new UsageEntry(UsageState::Broken));
        $this->use(EquipmentUnit::query()->latest('id')->firstOrFail(), '2026-06-18', new UsageEntry(UsageState::Idle, notes: 'Catatan rahasia'));
    }

    private function use(EquipmentUnit $unit, string $on, UsageEntry $entry): void
    {
        app(RecordUsage::class)->handle($this->supervisor, $this->project, Carbon::parse($on), [new UsageChange($unit->id, null, $entry)]);
    }

    private function setRate(): void
    {
        app(SetEquipmentRate::class)->handle($this->finance, $this->mixer, '260000', RateBasis::Day, Carbon::parse('2026-06-01'));
    }

    private function chargeRent(): void
    {
        $line = $this->rental->items()->sole();
        app(ChargeRental::class)->handle($this->finance, $line, today(), app(RentalProposals::class)->for($line)->quantity, null);
    }

    private function filter(string $search = ''): ReportFilter
    {
        return new ReportFilter(CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-30'), search: $search);
    }

    private function pdf(string $report, string $version, ?User $user = null): string
    {
        return $this->textOf((string) $this->actingAs($user ?? $this->finance)
            ->get(route('projects.reports.pdf', [$this->project, $report, $version, ...self::JUNE]))->assertOk()->getContent());
    }

    private function obstacle(string $search = ''): ?string
    {
        return app(ReportPrinter::class)->obstacle(app(EquipmentRecapReport::class), ReportVersion::External, $this->project, $this->filter($search));
    }

    public function test_both_versions_show_the_same_volumes_and_only_one_shows_costs_and_owners(): void
    {
        $this->setRate();
        $this->chargeRent();

        $internal = $this->pdf('rekap-alat', 'internal');
        $external = $this->pdf('rekap-alat', 'eksternal');

        foreach (['Molen beton', '1,5 hari', 'Rp286.000', 'Rp429.000', 'Ekskavator PC200', '10 hari', 'Rp2.090.000', 'Rp20.900.000', 'Mobilisasi alat', 'Rp3.300.000', 'Rp24.629.000'] as $shared) {
            $this->assertStringContainsString($shared, $internal);
            $this->assertStringContainsString($shared, $external);
        }

        foreach (['Rp390.000', 'Rp19.000.000', 'Vendor Rahasia', 'Milik sendiri', 'Menganggur', 'Selisih'] as $secret) {
            $this->assertStringContainsString($secret, $internal);
        }

        $this->assertStringContainsString('10,5', $external);
        $this->assertLacks(['rahasia', 'milik', 'sewa', 'menganggur', 'rusak', 'selisih', 'biaya', 'margin', 'Rp390.000', 'Rp19.000.000', $this->rental->number, $this->owned->code], $external);
    }

    public function test_the_external_version_never_even_asks_for_costs_or_owners(): void
    {
        $queries = '';
        DB::listen(function ($query) use (&$queries): void {
            $queries .= $query->sql."\n";
        });

        app(EquipmentRecapReport::class)->external($this->project, $this->filter());

        $this->assertStringContainsString('charge_entries', $queries);
        $this->assertLacks(['cost', 'charge_calculations', 'pricing_rules', 'vendors', 'rental', 'ownership', 'rate', 'holder'], $queries);
    }

    public function test_a_client_never_receives_a_report_from_which_a_cost_is_missing(): void
    {
        $this->assertStringContainsString('2 hari pakai alat yang belum punya tarif internal', (string) $this->obstacle());
        $this->assertStringContainsString("Catat dulu di {$this->rental->number}", (string) $this->obstacle('ekskavator'));
        $this->assertStringContainsString('2 hari pakai belum punya tarif internal', $this->pdf('rekap-alat', 'internal'));

        $this->setRate();
        $this->assertStringContainsString('Biaya sewa Ekskavator PC200 belum dicatat', (string) $this->obstacle());
        $this->assertNull($this->obstacle('molen'));

        $this->chargeRent();
        $this->assertNull($this->obstacle());
    }

    public function test_the_recap_of_all_costs_waits_for_the_same_things(): void
    {
        $gap = fn (): string => (string) app(ProjectCostReport::class)->gap($this->project, $this->filter());
        $this->assertStringContainsString('2 hari pakai alat yang belum punya tarif internal', $gap());
        $this->assertStringContainsString('Biaya sewa Ekskavator PC200 belum dicatat', $gap());

        $this->setRate();
        $this->chargeRent();
        $this->assertSame('', $gap());
        $external = $this->pdf('rekap-biaya', 'eksternal');
        $this->assertStringContainsString('Rp24.629.000', $external);
        $this->assertStringContainsString('1 kali', $external);
        $this->assertLacks(['rahasia', 'milik', 'sewa', $this->rental->number], $external);
    }

    public function test_the_recap_per_unit_tells_how_the_days_were_spent_without_prices(): void
    {
        $officer = $this->memberOf($this->project, DefaultRole::EquipmentOfficer);
        $this->setRate();

        $text = $this->pdf('pemakaian-alat', 'internal', $officer);

        // Five days there, of which 1.5 worked in 10.5 hours, one was broken, and two were not filled in.
        $this->assertStringContainsString("Molen beton {$this->owned->code} Milik sendiri 5 1,5 10,5 1 2", preg_replace('/\s+/', ' ', $text));
        $this->assertLacksAmounts($text);
        $this->actingAs($officer)->get(route('projects.reports.pdf', [$this->project, 'rekap-alat', 'internal', ...self::JUNE]))->assertNotFound();
        $this->actingAs($officer)->get(route('projects.reports.pdf', [$this->project, 'rekap-alat', 'eksternal', ...self::JUNE]))->assertNotFound();
    }

    public function test_excel_lists_every_cost_and_every_day(): void
    {
        $this->setRate();
        $rows = function (string $report): array {
            $response = $this->actingAs($this->finance)->get(route('projects.reports.sheet', [$this->project, $report, ...self::JUNE]))->assertOk();
            $rows = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(formatData: false);

            return array_values(array_filter($rows, fn (array $row): bool => is_numeric($row[0]) && $row[1] !== null));
        };

        $costs = $rows('rekap-alat');
        $this->assertSame(['Mobilisasi alat', 'Molen beton', 'Molen beton'], array_column($costs, 1));
        $this->assertSame(['Sewa', $this->rental->number, 'Vendor Rahasia'], array_slice($costs[0], 3, 3));
        $this->assertSame(['Alat sendiri', $this->owned->code], array_slice($costs[1], 3, 2));
        $this->assertEquals(260000, $costs[1][9]);

        $this->assertSame(['Dipakai', 'Menganggur', 'Setengah hari', 'Rusak'], array_column($rows('pemakaian-alat'), 5));
    }
}
