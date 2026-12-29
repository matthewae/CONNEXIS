<?php

namespace Tests\Feature\Core\Costing;

use App\Core\Access\DefaultRole;
use App\Core\Catalog\Models\Item;
use App\Core\Costing\CostLine;
use App\Core\Costing\CostRecorder;
use App\Core\Costing\FolderRecapLine;
use App\Core\Costing\Livewire\FolderCostPage;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Projects\Livewire\ProjectIndex;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectFolder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\ReadsPdf;
use Tests\TestCase;

/**
 * The primary and secondary building of one school, and a shophouse that has nothing to do with them.
 */
class FolderCostTest extends TestCase
{
    use ReadsPdf;

    private const JUNE = ['dari' => '2026-06-01', 'sampai' => '2026-06-30'];

    private ProjectFolder $school;

    private Project $primary;

    private Project $secondary;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-28 10:00');
        PricingRule::query()->create(['module' => 'material', 'method' => PricingMethod::Percentage, 'value' => '10', 'effective_from' => '2026-01-01']);
        PricingRule::query()->create(['module' => 'workforce', 'method' => PricingMethod::Percentage, 'value' => '20', 'effective_from' => '2026-01-01']);
        $this->finance = $this->userWithRole(DefaultRole::FinanceOfficer);
        $this->school = ProjectFolder::factory()->create(['name' => 'Revitalisasi Sekolah Alam']);
        $this->primary = Project::factory()->withModules()->for($this->school, 'folder')->create(['name' => 'Gedung SD', 'code' => 'ALAM-SD']);
        $this->secondary = Project::factory()->withModules()->for($this->school, 'folder')->create(['name' => 'Gedung SMP', 'code' => 'ALAM-SMP']);

        $this->cost($this->primary, 'material', '2026-05-20', '1000000');
        $this->cost($this->primary, 'workforce', '2026-06-13', '2000000');
        $this->cost($this->secondary, 'material', '2026-06-15', '500000');
        $this->cost(Project::factory()->withModules()->create(['name' => 'Ruko Melati']), 'material', '2026-06-15', '9900000');
    }

    private function cost(Project $project, string $module, string $on, string $amount): void
    {
        $line = $module === 'material'
            ? new CostLine('Semen', '10', $amount, Item::factory()->create()->id)
            : new CostLine('Tukang batu, hari kerja', '10', $amount);
        app(CostRecorder::class)->record($this->finance, $project, $module, $project, CarbonImmutable::parse($on), [$line]);
    }

    /**
     * @param  array<string, string>  $period
     * @return array<string, array{int, int, ?int}> cost, price, and difference per project, and of all together
     */
    private function amounts(User $reader, array $period = []): array
    {
        $recap = Livewire::actingAs($reader)->withQueryParams($period)->test(FolderCostPage::class, ['folder' => $this->school])->viewData('recap');
        $amounts = fn ($totals): array => [$totals->cost()->toInt(), $totals->price->toInt(), $totals->difference()?->toInt()];

        return [
            ...array_combine(
                array_map(fn (FolderRecapLine $line): string => $line->project->code, $recap->lines),
                array_map(fn (FolderRecapLine $line): array => $amounts($line->totals), $recap->lines),
            ),
            'semua' => $amounts($recap->totals),
        ];
    }

    public function test_projects_of_one_folder_stand_side_by_side_with_their_total(): void
    {
        $this->assertSame([
            'ALAM-SD' => [3000000, 3500000, 500000],
            'ALAM-SMP' => [500000, 550000, 50000],
            'semua' => [3500000, 4050000, 550000],
        ], $this->amounts($this->finance));

        $this->assertSame([
            'ALAM-SD' => [2000000, 2400000, 400000],
            'ALAM-SMP' => [500000, 550000, 50000],
            'semua' => [2500000, 2950000, 450000],
        ], $this->amounts($this->finance, self::JUNE));
    }

    public function test_it_opens_with_everything_since_the_first_cost(): void
    {
        Livewire::actingAs($this->finance)->test(FolderCostPage::class, ['folder' => $this->school])
            ->assertSet('from', '2026-05-20')->assertSet('until', '2026-06-28')
            ->assertSeeInOrder(['Material', 'Tenaga Kerja', 'Gedung SD', 'Rp1.000.000', 'Rp2.000.000', 'Rp3.000.000', 'Gedung SMP', 'Rp3.500.000'])
            ->assertDontSee('Ruko Melati')->assertDontSee('Hanya proyek yang boleh Anda buka')
            ->set('until', '2026-05-01')->call('show')->assertHasErrors('until')->assertDontSee('Rp3.500.000')
            ->set('until', '2026-05-31')->call('show')->assertHasNoErrors()->assertSee('Rp1.000.000')->assertDontSee('Rp2.000.000')
            ->set('from', '2026-05-30')->call('show')->assertSee('Belum ada biaya pada periode ini');
    }

    public function test_a_manager_of_one_project_sees_only_that_project_and_is_told_so(): void
    {
        $manager = $this->memberOf($this->primary, DefaultRole::ProjectManager);

        $this->assertSame(['ALAM-SD', 'semua'], array_keys($this->amounts($manager)));
        $this->assertSame([3000000, 3500000, 500000], $this->amounts($manager)['semua']);
        $this->actingAs($manager)->get(route('folders.costs.index', $this->school))->assertOk()
            ->assertSee('Hanya proyek yang boleh Anda buka')->assertDontSee('Gedung SMP');

        $text = $this->textOf((string) $this->get(route('folders.costs.pdf', [$this->school, ...self::JUNE]))->assertOk()->getContent());
        $this->assertStringContainsString("Hanya memuat proyek yang boleh dibuka {$manager->name}", $text);
        $this->assertLacks(['Gedung SMP', 'Rp500.000'], $text);
    }

    public function test_who_may_not_see_costs_does_not_get_the_recap(): void
    {
        foreach ([DefaultRole::ProcurementOfficer, DefaultRole::SiteSupervisor, DefaultRole::WorkforceAdministrator] as $role) {
            $user = $this->memberOf($this->primary, $role);

            foreach (['index', 'pdf', 'sheet'] as $page) {
                $this->actingAs($user)->get(route("folders.costs.{$page}", [$this->school, ...self::JUNE]))->assertNotFound();
            }

            Livewire::actingAs($user)->test(ProjectIndex::class)->assertSee('Gedung SD')->assertDontSee('Rekap biaya');
        }

        Livewire::actingAs($this->memberOf($this->primary, DefaultRole::ProjectManager))->test(ProjectIndex::class)
            ->assertSee('Rekap biaya')->assertDontSee('Atur folder');
    }

    public function test_access_that_was_withdrawn_ends_on_the_open_page(): void
    {
        $manager = $this->memberOf($this->primary, DefaultRole::ProjectManager);
        $page = Livewire::actingAs($manager)->test(FolderCostPage::class, ['folder' => $this->school]);
        $this->primary->members()->whereBelongsTo($manager)->delete();
        $this->app->forgetScopedInstances();

        $page->call('show')->assertNotFound();
    }

    public function test_the_pdf_and_excel_are_internal_and_hold_all_projects(): void
    {
        $response = $this->actingAs($this->finance)->get(route('folders.costs.pdf', [$this->school, ...self::JUNE]))->assertOk();
        $this->assertStringContainsString('INTERNAL_rekap-biaya-folder_revitalisasi-sekolah-alam_2026-06-01_2026-06-30.pdf', (string) $response->headers->get('Content-Disposition'));
        $text = $this->textOf((string) $response->getContent());

        foreach (['Internal, tidak untuk diedarkan', 'Revitalisasi Sekolah Alam', '1 sampai 30 Juni 2026', 'Gedung SD', 'Gedung SMP', 'Rp2.500.000', 'Rp2.950.000', 'Rp450.000', 'Semua proyek per bidang'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }

        $sheet = $this->get(route('folders.costs.sheet', [$this->school, ...self::JUNE]))->assertOk();
        $rows = array_slice(IOFactory::load($sheet->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(formatData: false), 5);
        $this->assertSame([['Gedung SD', 'ALAM-SD', 'Tenaga Kerja'], ['Gedung SMP', 'ALAM-SMP', 'Material']], array_map(fn (array $row): array => [$row[0], $row[1], $row[3]], $rows));
    }

    public function test_a_folder_without_projects_and_an_address_without_a_period_have_no_recap(): void
    {
        $this->actingAs($this->finance)->get(route('folders.costs.index', ProjectFolder::factory()->create()))->assertNotFound();
        $this->actingAs($this->finance)->get(route('folders.costs.pdf', $this->school))->assertNotFound();
        $this->actingAs($this->finance)->get(route('folders.costs.sheet', [$this->school, 'dari' => 'x', 'sampai' => '2026-06-30']))->assertNotFound();
    }
}
