<?php

namespace Tests\Feature\Core\Costing;

use App\Core\Access\DefaultRole;
use App\Core\Catalog\Models\Item;
use App\Core\Costing\CostLine;
use App\Core\Costing\CostRecorder;
use App\Core\Costing\CostTotals;
use App\Core\Costing\Models\ChargeEntry;
use App\Core\Costing\Models\CostEntry;
use App\Core\Costing\ProjectCostReport;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\Livewire\ReportIndex;
use App\Core\Reporting\Models\IssuedReport;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\ReadsPdf;
use Tests\TestCase;

/**
 * In June, a project used cement, paid masons, and used a mixer. Two bags were lost, and one mason was ill.
 */
class ProjectCostReportTest extends TestCase
{
    use ReadsPdf;

    private const JUNE = ['dari' => '2026-06-01', 'sampai' => '2026-06-30'];

    private Project $project;

    private User $finance;

    private Item $cement;

    private Item $mixer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo('2026-06-28 10:00');
        $this->project = Project::factory()->withModules()->create(['name' => 'Ruko Melati', 'code' => 'RM-01']);
        $this->finance = $this->memberOf($this->project, DefaultRole::FinanceOfficer);
        $this->cement = Item::factory()->create(['name' => 'Semen Portland', 'code' => 'MAT-0001']);
        $this->mixer = Item::factory()->create(['name' => 'Molen beton', 'code' => 'ALT-0001']);
        $this->margin('material', '10');
        $this->margin('equipment', '10');
    }

    private function margin(string $module, string $percent): void
    {
        PricingRule::query()->create(['module' => $module, 'method' => PricingMethod::Percentage, 'value' => $percent, 'effective_from' => '2026-01-01']);
    }

    private function cost(string $module, string $on, CostLine ...$lines): void
    {
        app(CostRecorder::class)->record($this->finance, $this->project, $module, $this->project, CarbonImmutable::parse($on), array_values($lines));
    }

    private function recordJune(): void
    {
        $this->cost('material', '2026-06-10',
            new CostLine('Semen Portland', '30', '1962960', $this->cement->id),
            new CostLine('Semen Portland', '2', '130864', $this->cement->id, isChargeable: false),
        );
        $this->cost('workforce', '2026-06-13',
            new CostLine('Tukang batu, hari kerja', '12', '1800000'),
            new CostLine('Tukang batu, jam lembur', '5', '125000'),
            new CostLine('Tukang batu, izin atau sakit yang dibayar', '1', '150000', isChargeable: false),
            new CostLine('Tambahan upah', '1', '50000', isChargeable: false),
        );
        $this->cost('equipment', '2026-06-15', new CostLine('Molen beton, hari', '1.5', '390000', $this->mixer->id));
    }

    private function filter(): ReportFilter
    {
        return new ReportFilter(CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-30'));
    }

    private function report(): ProjectCostReport
    {
        return app(ProjectCostReport::class);
    }

    private function pdf(string $version): string
    {
        $response = $this->actingAs($this->finance)->get(route('projects.reports.pdf', [$this->project, 'rekap-biaya', $version, ...self::JUNE]));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');

        return $this->textOf((string) $response->getContent());
    }

    /**
     * @return list<array{string, list<array{string, string, float}>}> module with name, unit, and quantity of its rows
     */
    private function volumes(ReportVersion $version): array
    {
        $data = $version === ReportVersion::Internal
            ? $this->report()->internal($this->finance, $this->project, $this->filter())->data
            : $this->report()->external($this->project, $this->filter())->data;

        return array_map(fn (array $section): array => [$section['name'], $section['rows']->where('is_chargeable', true)
            ->map(fn (array $row): array => [$row['name'], $row['unit'], (float) $row['quantity']])->values()->all()], $data['sections']);
    }

    public function test_both_versions_show_the_same_volumes_and_prices_but_only_one_shows_costs(): void
    {
        $this->margin('workforce', '20');
        $this->recordJune();

        $internal = $this->pdf('internal');
        $external = $this->pdf('eksternal');

        foreach (['Ruko Melati', '1 sampai 30 Juni 2026', 'Material', 'Tenaga Kerja', 'Alat', 'MAT-0001', '12 hari kerja', '5 jam lembur', '1,5 hari',
            "30 {$this->cement->unit->symbol}", 'Rp2.159.256', 'Rp2.160.000', 'Rp150.000', 'Rp2.310.000', 'Rp429.000', 'Rp4.898.256'] as $shared) {
            $this->assertStringContainsString($shared, $internal);
            $this->assertStringContainsString($shared, $external);
        }

        // Charged 4.277.960 and carried 330.864, so 289.432 of the price is left.
        foreach (['Internal, tidak untuk diedarkan', 'Rp1.962.960', 'Rp4.277.960', 'Rp330.864', 'Rp4.608.824', 'Rp289.432', 'Tambahan upah', 'Ditanggung perusahaan'] as $secret) {
            $this->assertStringContainsString($secret, $internal);
        }

        $this->assertLacks(['Rp1.962.960', 'Rp1.800.000', 'Rp390.000', 'Rp330.864', 'Rp4.608.824', 'selisih', 'margin', 'internal', 'upah', 'izin', 'ditanggung', 'sewa', '20%'], $external);
        $this->assertSame($this->volumes(ReportVersion::Internal), $this->volumes(ReportVersion::External));
    }

    public function test_the_external_version_never_even_asks_for_costs(): void
    {
        $this->margin('workforce', '20');
        $this->recordJune();
        $queries = '';
        DB::listen(function ($query) use (&$queries): void {
            $queries .= $query->sql."\n";
        });

        $this->report()->external($this->project, $this->filter());

        $this->assertStringContainsString('charge_entries', $queries);
        $this->assertLacks(['cost', 'charge_calculations', 'pricing_rules', 'vendors', 'pays', 'wage', 'rental', 'is_chargeable'], $queries);
    }

    public function test_nothing_is_lost_or_counted_twice(): void
    {
        $this->margin('workforce', '20');
        $this->recordJune();
        $this->travelTo('2026-07-02');
        $this->cost('material', '2026-07-01', new CostLine('Semen Portland', '4', '270000', $this->cement->id));

        $data = $this->report()->internal($this->finance, $this->project, $this->filter())->data;
        $costs = CostEntry::query()->whereDate('occurred_on', '<=', '2026-06-30');
        $this->assertEquals($costs->sum('total_cost'), (string) $data['totals']->cost());
        $this->assertEquals(ChargeEntry::query()->whereDate('occurred_on', '<=', '2026-06-30')->sum('total_price'), (string) $data['totals']->price);
        $this->assertSame(
            (string) $data['totals']->cost(),
            (string) array_reduce($data['sections'], fn ($sum, array $section) => $sum === null ? $section['totals']->cost() : $sum->plus($section['totals']->cost())),
        );
    }

    public function test_a_cancelled_cost_disappears_from_both_versions(): void
    {
        $this->margin('workforce', '20');
        $this->cost('workforce', '2026-06-13', new CostLine('Tukang batu, hari kerja', '12', '1800000'));
        app(CostRecorder::class)->reverse($this->finance, $this->project, CarbonImmutable::parse('2026-06-20'));

        $this->assertSame([], $this->volumes(ReportVersion::Internal));
        $this->assertSame([], $this->volumes(ReportVersion::External));

        // Cancelled a month later, it is taken back there, and still under its own name.
        $this->cost('workforce', '2026-05-30', new CostLine('Kenek, hari kerja', '3', '300000'));
        app(CostRecorder::class)->reverse($this->finance, $this->project, CarbonImmutable::parse('2026-06-21'));
        $expected = [['Tenaga Kerja', [['Kenek', 'hari kerja', -3.0]]]];
        $this->assertSame([$expected, $expected], [$this->volumes(ReportVersion::Internal), $this->volumes(ReportVersion::External)]);
    }

    public function test_an_item_that_was_renamed_stays_one_row(): void
    {
        $this->cost('material', '2026-06-10', new CostLine('Semen Portland', '30', '1962960', $this->cement->id));
        $this->cement->update(['name' => 'Semen Portland 50 kg']);
        $this->cost('material', '2026-06-11', new CostLine('Semen Portland 50 kg', '10', '654320', $this->cement->id));

        $unit = $this->cement->unit->symbol;
        $this->assertSame([['Material', [['Semen Portland 50 kg', $unit, 40.0]]]], $this->volumes(ReportVersion::Internal));
        $this->assertSame([['Material', [['Semen Portland 50 kg', $unit, 40.0]]]], $this->volumes(ReportVersion::External));
    }

    public function test_costs_without_a_price_block_the_client_version_and_name_the_missing_margin(): void
    {
        $this->recordJune();
        $page = Livewire::actingAs($this->finance)->withQueryParams(['laporan' => 'rekap-biaya', ...self::JUNE])
            ->test(ReportIndex::class, ['project' => $this->project])
            ->assertSee('2 biaya belum punya harga klien')->assertSee('dari margin Tenaga Kerja yang berlaku')->assertDontSee('Terbitkan PDF');

        $internal = $this->pdf('internal');
        $this->assertStringContainsString('Belum ada harga klien', $internal);
        $this->assertStringContainsString('Belum lengkap', $internal);

        $page->call('calculateMissing')->assertDispatched('toast', message: 'Belum ada margin yang berlaku pada tanggal biayanya. Atur margin dengan tanggal mulai yang lebih awal.', type: 'success');
        $this->margin('workforce', '20');
        $page->call('calculateMissing')->assertDispatched('toast', message: '2 biaya sudah punya harga klien.', type: 'success')->assertSee('Terbitkan PDF');

        // The margin of one module changes. Prices of the others are calculated again to the same amount.
        PricingRule::query()->where('module', 'workforce')->update(['value' => '30']);
        $page->call('calculateAgain')->assertDispatched('toast', message: 'Harga klien untuk 4 biaya dihitung ulang.', type: 'success');
        $this->assertEquals(2159256 + 1925000 * 1.3 + 429000, ChargeEntry::query()->current()->sum('total_price'));
    }

    public function test_a_client_version_is_issued_with_a_number(): void
    {
        $this->margin('workforce', '20');
        $this->recordJune();
        Livewire::actingAs($this->finance)->withQueryParams(['laporan' => 'rekap-biaya', ...self::JUNE])
            ->test(ReportIndex::class, ['project' => $this->project])->call('issue')->assertRedirect();

        $issued = IssuedReport::query()->with('document.latestVersion')->sole();
        $this->assertSame(['001/LAP/RM-01/VI/2026', 'rekap-biaya'], [$issued->number, $issued->report]);
        $this->assertStringContainsString('Rp4.898.256', $this->textOf((string) Storage::disk('local')->get($issued->document->latestVersion->path)));
    }

    public function test_only_those_who_may_know_the_wages_see_the_internal_recap(): void
    {
        $this->recordJune();
        $path = fn (string $version): string => route('projects.reports.pdf', [$this->project, 'rekap-biaya', $version, ...self::JUNE]);

        foreach ([DefaultRole::ProjectManager, DefaultRole::FinanceOfficer] as $role) {
            $this->actingAs($this->memberOf($this->project, $role))->get($path('internal'))->assertOk();
        }

        // Someone who buys sees purchase prices, but neither wages nor what the client pays.
        foreach ([DefaultRole::ProcurementOfficer, DefaultRole::WorkforceAdministrator, DefaultRole::SiteSupervisor, DefaultRole::EquipmentOfficer] as $role) {
            $user = $this->memberOf($this->project, $role);
            $this->actingAs($user)->get($path('internal'))->assertNotFound();
            $this->actingAs($user)->get($path('eksternal'))->assertNotFound();
            $this->actingAs($user)->get(route('projects.reports.sheet', [$this->project, 'rekap-biaya', ...self::JUNE]))->assertNotFound();
        }

        $this->actingAs($this->memberOf(Project::factory()->withModules()->create(), DefaultRole::FinanceOfficer))->get($path('internal'))->assertNotFound();
    }

    public function test_a_category_or_name_in_the_address_does_not_hide_a_part_of_the_costs(): void
    {
        $this->assertEquals($this->filter(), $this->report()->filter([...self::JUNE, 'kategori' => (string) $this->cement->item_category_id, 'cari' => 'semen']));
    }

    public function test_costs_of_a_module_that_was_switched_off_still_count(): void
    {
        $this->recordJune();
        app(ModuleActivation::class)->setForProject($this->project, 'equipment', false);

        $this->assertSame(['Material', 'Tenaga Kerja', 'Alat'], array_column($this->volumes(ReportVersion::Internal), 0));
        $this->assertSame(['workforce' => 2], app(ReportPrinter::class)->countUnpriced($this->report(), $this->project, $this->filter()));
    }

    public function test_excel_lists_every_cost_with_its_module(): void
    {
        $this->recordJune();
        $response = $this->actingAs($this->finance)->get(route('projects.reports.sheet', [$this->project, 'rekap-biaya', ...self::JUNE]))->assertOk();
        $rows = array_slice(IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(formatData: false), 5);

        $this->assertCount(7, $rows);
        $this->assertSame(['Material', 'Semen Portland', 'MAT-0001'], array_slice($rows[0], 1, 3));
        $this->assertEquals([30, 1962960, 2159256, 196296, 'Klien'], [$rows[0][4], $rows[0][7], $rows[0][9], $rows[0][10], $rows[0][11]]);
        $this->assertSame(['Tenaga Kerja', 'Tukang batu', null], array_slice($rows[2], 1, 3));
        $this->assertSame(['hari kerja', null, 'Klien'], [$rows[2][5], $rows[2][9], $rows[2][11]]);
        $this->assertSame(['Tambahan upah', 'Perusahaan'], [$rows[5][2], $rows[5][11]]);
        $this->assertSame(['Alat', 'Molen beton', 'hari'], [$rows[6][1], $rows[6][2], $rows[6][5]]);
    }

    public function test_the_difference_waits_for_every_price(): void
    {
        $row = ['is_chargeable' => true, 'total_cost' => '100', 'total_price' => '120', 'unpriced' => 0];

        $this->assertSame('-30', (string) CostTotals::of([$row, ['is_chargeable' => false, 'total_cost' => '50', 'total_price' => null, 'unpriced' => 0]])->difference());
        $this->assertNull(CostTotals::of([$row, ['is_chargeable' => true, 'total_cost' => '50', 'total_price' => null, 'unpriced' => 1]])->difference());
    }
}
