<?php

namespace Tests\Feature\Material;

use App\Core\Access\DefaultRole;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemPrice;
use App\Core\Catalog\Models\Vendor;
use App\Core\Costing\Models\CostEntry;
use App\Core\Documents\Actions\ChangeDocument;
use App\Core\Documents\DocumentStatus;
use App\Core\Documents\Models\DocumentVersion;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Projects\Models\Project;
use App\Core\Reporting\Actions\IssueReport;
use App\Core\Reporting\Livewire\ReportIndex;
use App\Core\Reporting\Models\IssuedReport;
use App\Core\Reporting\ReportFilter;
use App\Core\Reporting\ReportPrinter;
use App\Core\Reporting\ReportVersion;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Inventory\Actions\RecordStockDocument;
use App\Modules\Inventory\Contracts\StockReceipt;
use App\Modules\Inventory\Contracts\StockReceiptLine;
use App\Modules\Inventory\Contracts\StockRecorder;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\StockDocumentType;
use App\Modules\Material\Reports\MaterialUsageReport;
use App\Modules\Material\Reports\StockBookReport;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

class ReportTest extends TestCase
{
    private const JUNE = ['dari' => '2026-06-01', 'sampai' => '2026-06-30'];

    private Project $project;

    private User $keeper;

    private User $finance;

    private Item $cement;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo('2026-06-20 10:00');
        $this->project = Project::factory()->withModules()->create(['name' => 'Ruko Melati', 'code' => 'RM-01']);
        $this->keeper = $this->memberOf($this->project, DefaultRole::WarehouseOfficer);
        $this->finance = $this->memberOf($this->project, DefaultRole::FinanceOfficer);
        $this->cement = Item::factory()->create(['name' => 'Semen Portland', 'code' => 'MAT-0001']);
        $this->warehouse = Warehouse::factory()->for($this->project)->create();

        DB::transaction(fn () => app(StockRecorder::class)->receive($this->keeper, $this->project, new StockReceipt(
            $this->project, $this->warehouse->id, 'BTB-RAHASIA', CarbonImmutable::parse('2026-05-28'), Vendor::factory()->create(['name' => 'Toko Rahasia'])->id,
            [new StockReceiptLine($this->cement->id, '100', '6543200')],
        )));
        $this->record(StockDocumentType::Issue, '30', '2026-06-10');
    }

    private function record(StockDocumentType $type, string $quantity, string $on, ?Item $item = null): void
    {
        $item ??= $this->cement;
        app(RecordStockDocument::class)->handle($this->keeper, $this->project, $type, [
            'warehouse_id' => $this->warehouse->id, 'destination_warehouse_id' => null, 'occurred_on' => $on,
            'work_area' => 'Catatan rahasia', 'received_by' => null, 'reason' => null,
        ], [['item_id' => $item->id, 'unit_id' => $item->unit_id, 'quantity' => $quantity, 'notes' => null]]);
    }

    private function margin(string $percent, string $from = '2026-01-01'): void
    {
        PricingRule::query()->create(['module' => 'material', 'method' => PricingMethod::Percentage, 'value' => $percent, 'effective_from' => $from]);
    }

    private function priced(string $percent = '10'): self
    {
        $this->margin($percent);
        Livewire::actingAs($this->finance)->withQueryParams(['laporan' => 'pemakaian-material', ...self::JUNE])
            ->test(ReportIndex::class, ['project' => $this->project])->call('calculateMissing');

        return $this;
    }

    private function filter(): ReportFilter
    {
        return new ReportFilter(CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-30'));
    }

    private function pdf(string $report, string $version, ?User $user = null): string
    {
        $response = $this->actingAs($user ?? $this->finance)->get(route('projects.reports.pdf', [$this->project, $report, $version, ...self::JUNE]));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');

        return $this->textOf((string) $response->getContent());
    }

    /**
     * The words in a PDF file, read from its compressed pages.
     */
    private function textOf(string $pdf): string
    {
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $streams);
        $text = '';

        foreach ($streams[1] as $stream) {
            preg_match_all('/\(((?:\\\\.|[^\\\\()])*)\)/s', (string) @gzuncompress($stream), $words);
            $text .= implode(' ', array_map(stripslashes(...), $words[1])).' ';
        }

        return $text;
    }

    /**
     * @param  list<string>  $words
     */
    private function assertLacks(array $words, string $text): void
    {
        foreach ($words as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $text);
        }
    }

    /**
     * Looks at the start of words only, because a made-up name such as "Narpati" contains "rp" too.
     */
    private function assertLacksAmounts(string $text): void
    {
        $this->assertDoesNotMatchRegularExpression('/\bRp/i', $text);
    }

    public function test_both_versions_of_the_usage_report_show_the_same_volume_but_only_one_shows_the_cost(): void
    {
        $this->priced();

        $internal = $this->pdf('pemakaian-material', 'internal');
        $external = $this->pdf('pemakaian-material', 'eksternal');

        foreach (['Semen Portland', 'MAT-0001', "30 {$this->cement->unit->symbol}", 'Rp71.975,20', 'Rp2.159.256', 'Ruko Melati', '1 sampai 30 Juni 2026'] as $shared) {
            $this->assertStringContainsString($shared, $internal);
            $this->assertStringContainsString($shared, $external);
        }

        foreach (['Internal, tidak untuk diedarkan', 'Rp1.962.960', 'Rp196.296', 'Selisih'] as $secret) {
            $this->assertStringContainsString($secret, $internal);
        }

        $this->assertLacks(['Rp1.962.960', 'Rp196.296', 'Selisih', 'biaya', 'margin', 'internal', '10%', 'Toko Rahasia', 'rahasia'], $external);
    }

    public function test_the_external_stock_book_shows_volumes_without_vendor_source_and_value(): void
    {
        $internal = $this->pdf('buku-material', 'internal');
        $external = $this->pdf('buku-material', 'eksternal');

        foreach (['Semen Portland', 'MAT-0001', 'Stok sebelum 1 Jun 2026', '10 Jun 2026'] as $shared) {
            $this->assertStringContainsString($shared, $internal);
            $this->assertStringContainsString($shared, $external);
        }

        $unit = $this->cement->unit->symbol;
        $this->assertStringContainsString(' 100 Rp6.543.200 10 Jun 2026 30 70 ', $internal);
        $this->assertStringContainsString(" 100 {$unit} 10 Jun 2026 30 {$unit} 70 {$unit} ", $external);

        foreach (['Catatan rahasia', 'Rp1.962.960', 'Rp4.580.240'] as $secret) {
            $this->assertStringContainsString($secret, $internal);
        }

        $this->assertLacksAmounts($external);
        $this->assertLacks(['rahasia', 'Barang keluar', 'bukti', 'nilai', 'internal'], $external);
    }

    public function test_the_external_versions_never_even_ask_the_database_for_costs(): void
    {
        $this->priced();
        $queries = '';
        DB::listen(function ($query) use (&$queries): void {
            $queries .= $query->sql."\n";
        });

        app(MaterialUsageReport::class)->external($this->project, $this->filter());
        app(StockBookReport::class)->external($this->project, $this->filter());

        $this->assertStringContainsString('charge_entries', $queries);
        $this->assertLacks(['cost_entries', 'charge_calculations', 'pricing_rules', 'vendors', 'value', 'unit_cost', 'description', 'reference_number'], $queries);
    }

    public function test_goods_that_came_back_are_subtracted_in_both_versions(): void
    {
        $this->priced();
        $issue = CostEntry::query()->firstOrFail();
        DB::table('cost_entries')->insert([...$issue->only('project_id', 'module', 'source_type', 'source_id', 'item_id', 'description', 'created_by'), 'occurred_on' => '2026-06-12', 'quantity' => -30, 'unit_cost' => $issue->unit_cost, 'total_cost' => -1962960, 'is_chargeable' => true, 'reverses_id' => $issue->id, 'created_at' => now()]);
        $this->priced();

        $report = app(MaterialUsageReport::class);
        $this->assertCount(0, $report->external($this->project, $this->filter())->data['rows']);
        $this->assertCount(0, $report->internal($this->finance, $this->project, $this->filter())->data['charged']);
    }

    public function test_an_external_report_is_blocked_while_a_price_is_missing(): void
    {
        $page = Livewire::actingAs($this->finance)->withQueryParams(['laporan' => 'pemakaian-material', ...self::JUNE])
            ->test(ReportIndex::class, ['project' => $this->project])
            ->assertSee('1 pemakaian belum punya harga klien')->assertDontSee('Terbitkan PDF');

        $this->actingAs($this->finance)->get(route('projects.reports.pdf', [$this->project, 'pemakaian-material', 'eksternal', ...self::JUNE]))
            ->assertRedirect(route('projects.reports.index', [$this->project, 'laporan' => 'pemakaian-material', ...self::JUNE]));
        $this->assertStringContainsString('Belum ada harga klien', $this->pdf('pemakaian-material', 'internal'));

        $page->call('issue')->assertDispatched('toast', message: 'Masih ada pemakaian tanpa harga klien. Hitung harganya dulu.', type: 'error');
        $this->assertSame(0, IssuedReport::query()->count());

        $page->call('calculateMissing')->assertDispatched('toast', message: 'Belum ada margin yang berlaku pada tanggal pemakaiannya. Atur margin dengan tanggal mulai yang lebih awal.', type: 'success');
        $this->margin('10');
        $page->call('calculateMissing')->assertSee('Terbitkan PDF')->assertDontSee('belum punya harga klien');
    }

    public function test_goods_that_leave_without_a_price_while_the_pdf_is_being_made_stop_it(): void
    {
        $this->margin('10', from: '2026-06-05');
        Livewire::actingAs($this->finance)->withQueryParams(['laporan' => 'pemakaian-material', ...self::JUNE])
            ->test(ReportIndex::class, ['project' => $this->project])->call('calculateMissing');
        $hasLeft = false;
        DB::listen(function ($query) use (&$hasLeft): void {
            if (! $hasLeft && str_contains($query->sql, 'SUM(charge_entries.total_price)')) {
                $hasLeft = true;
                $this->record(StockDocumentType::Issue, '5', '2026-06-02');
            }
        });

        try {
            app(ReportPrinter::class)->print($this->finance, app(MaterialUsageReport::class), ReportVersion::External, $this->project, $this->filter());
            $this->fail('A client would miss five bags without knowing it.');
        } catch (BusinessRuleViolation $exception) {
            $this->assertTrue($hasLeft);
            $this->assertSame('Masih ada pemakaian tanpa harga klien. Hitung harganya dulu.', $exception->getMessage());
        }
    }

    public function test_an_issued_pdf_gets_a_number_and_is_kept_exactly_as_it_was(): void
    {
        $this->priced();
        $preview = $this->pdf('pemakaian-material', 'eksternal');

        Livewire::actingAs($this->finance)->withQueryParams(['laporan' => 'pemakaian-material', ...self::JUNE])
            ->test(ReportIndex::class, ['project' => $this->project])->call('issue')->assertRedirect();

        $issued = IssuedReport::query()->with('document.latestVersion')->firstOrFail();
        $file = $issued->document->latestVersion;
        $this->assertSame('001/LAP/RM-01/VI/2026', $issued->number);
        $this->assertSame([DocumentStatus::Issued, '001/LAP/RM-01/VI/2026'], [$issued->document->status, $issued->document->reference_number]);
        $this->assertSame('EKSTERNAL_001-LAP-RM-01-VI-2026_rekap-pemakaian-material.pdf', $file->original_name);

        $this->record(StockDocumentType::Issue, '5', '2026-06-11');
        $kept = $this->textOf((string) Storage::disk('local')->get($file->path));
        $this->assertStringContainsString('001/LAP/RM-01/VI/2026', $kept);
        $this->assertStringContainsString('Rp2.159.256', $kept);
        $this->assertLacks(['Pratinjau', 'Rp1.962.960'], $kept);
        $this->assertStringContainsString('Pratinjau, belum diterbitkan', $preview);

        $this->get(route('projects.documents.file', [$this->project, $issued->document_id, 1]))
            ->assertOk()->assertHeader('Content-Disposition', "inline; filename={$file->original_name}");
        $this->assertSame([], glob(storage_path('framework/cache/pdf/*.pdf')) ?: []);
    }

    public function test_a_revision_refers_to_the_pdf_it_replaces_and_each_pdf_is_revised_once(): void
    {
        $this->priced();
        $issue = app(IssueReport::class);
        $report = app(MaterialUsageReport::class);
        $first = $issue->handle($this->finance, $report, $this->project, $this->filter());

        Livewire::actingAs($this->finance)->withQueryParams(['laporan' => 'pemakaian-material', ...self::JUNE, 'revisi' => $first->id])
            ->test(ReportIndex::class, ['project' => $this->project])
            ->assertSee("pengganti {$first->number}")->call('issue');

        $second = IssuedReport::query()->latest('id')->firstOrFail();
        $this->assertSame($first->id, $second->replaces_id);
        $this->assertStringContainsString($first->number, $this->textOf((string) Storage::disk('local')->get(DocumentVersion::query()->latest('id')->firstOrFail()->path)));

        $this->expectExceptionObject(new BusinessRuleViolation("{$first->number} sudah direvisi. Buat revisi dari PDF yang terbaru."));
        $issue->handle($this->finance, $report, $this->project, $this->filter(), $first);
    }

    public function test_an_issued_pdf_cannot_be_changed_or_cancelled_as_a_document(): void
    {
        $this->priced();
        $document = app(IssueReport::class)->handle($this->finance, app(MaterialUsageReport::class), $this->project, $this->filter())->document;
        $administrator = $this->userWithRole(DefaultRole::SuperAdministrator);
        $change = app(ChangeDocument::class);

        foreach ([
            fn () => $change->addVersion($administrator, $document, UploadedFile::fake()->createWithContent('baru.pdf', "%PDF-1.4\n%%EOF"), 'Baru'),
            fn () => $change->void($administrator, $document, 'Salah'),
            fn () => $change->submitForApproval($administrator, $document),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('An issued PDF was changed.');
            } catch (BusinessRuleViolation) {
                $this->assertSame([DocumentStatus::Issued, 1], [$document->refresh()->status, $document->versions()->count()]);
            }
        }
    }

    public function test_a_failed_issue_gives_its_number_back(): void
    {
        $this->priced();
        Storage::shouldReceive('disk')->andThrow(new BusinessRuleViolation('Penuh'));

        try {
            app(IssueReport::class)->handle($this->finance, app(MaterialUsageReport::class), $this->project, $this->filter());
            $this->fail('The file could not be stored.');
        } catch (BusinessRuleViolation) {
            $this->assertSame(0, IssuedReport::query()->count());
            $this->assertDatabaseMissing('number_sequences', ['code' => 'LAP']);
            $this->assertSame([], glob(storage_path('framework/cache/pdf/*.pdf')) ?: []);
        }
    }

    public function test_each_version_needs_its_own_permission(): void
    {
        $this->priced();
        $url = fn (string $report, string $version): string => route('projects.reports.pdf', [$this->project, $report, $version, ...self::JUNE]);

        $this->actingAs($this->keeper)->get($url('buku-material', 'internal'))->assertOk();
        $this->get($url('buku-material', 'eksternal'))->assertNotFound();
        $this->get($url('pemakaian-material', 'internal'))->assertNotFound();
        $this->get($url('pemakaian-material', 'eksternal'))->assertNotFound();
        $this->get(route('projects.reports.sheet', [$this->project, 'pemakaian-material', ...self::JUNE]))->assertNotFound();
        $this->get(route('projects.reports.index', $this->project))->assertOk()->assertSee('Buku Material')->assertDontSee('Rekap pemakaian material')->assertDontSee('PDF yang sudah diterbitkan');

        $this->actingAs($this->memberOf($this->project, DefaultRole::WorkforceAdministrator))->get(route('projects.reports.index', $this->project))->assertNotFound();
        $this->actingAs($this->memberOf(Project::factory()->withModules()->create(), DefaultRole::FinanceOfficer))->get($url('pemakaian-material', 'internal'))->assertNotFound();

        $this->expectException(AuthorizationException::class);
        app(IssueReport::class)->handle($this->keeper, app(StockBookReport::class), $this->project, $this->filter());
    }

    public function test_a_warehouse_officer_prints_the_stock_book_without_values(): void
    {
        $text = $this->pdf('buku-material', 'internal', $this->keeper);

        $this->assertStringContainsString('Catatan rahasia', $text);
        $this->assertLacksAmounts($text);
        $this->assertLacks(['Nilai'], $text);
        $headings = $this->sheet('buku-material', $this->keeper)->rangeToArray('A5:O5')[0];
        $this->assertContains('Vendor', $headings);
        $this->assertNotContains('Nilai barang', $headings);
    }

    private function sheet(string $report, User $user): Worksheet
    {
        $response = $this->actingAs($user)->get(route('projects.reports.sheet', [$this->project, $report, ...self::JUNE]));
        $response->assertOk()->assertDownload("INTERNAL_{$this->slugOf($report)}_RM-01_2026-06-01_2026-06-30.xlsx");

        return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    }

    private function slugOf(string $report): string
    {
        return $report === 'buku-material' ? 'buku-material' : 'rekap-pemakaian-material';
    }

    public function test_excel_holds_real_numbers_and_dates_and_says_that_it_is_internal(): void
    {
        $this->priced();

        $sheet = $this->sheet('pemakaian-material', $this->finance);

        $this->assertSame(['Rekap pemakaian material', 'Internal, tidak untuk diedarkan', 'Ruko Melati (RM-01), 1 sampai 30 Juni 2026'], [$sheet->getCell('A1')->getValue(), $sheet->getCell('A2')->getValue(), $sheet->getCell('A3')->getValue()]);
        $this->assertSame('10/06/2026', $sheet->getCell('A6')->getFormattedValue());
        $this->assertEquals(['Semen Portland', 'MAT-0001', 30, $this->cement->unit->symbol, 65432, 1962960, 71975.2, 2159256, 196296, 'Klien'], $sheet->rangeToArray('B6:K6', formatData: false)[0]);
    }

    public function test_a_name_that_looks_like_a_formula_stays_text_in_excel(): void
    {
        $this->cement->update(['name' => '=HYPERLINK("http://contoh.test")']);

        $cell = $this->sheet('buku-material', $this->finance)->getCell('A6');

        $this->assertSame([DataType::TYPE_STRING, '=HYPERLINK("http://contoh.test")'], [$cell->getDataType(), (string) $cell->getValue()]);
    }

    public function test_a_report_always_needs_a_readable_period(): void
    {
        $this->actingAs($this->finance);

        foreach ([[], ['dari' => '2026-06-01'], ['dari' => 'x', 'sampai' => '2026-06-30'], ['dari' => '2026-06-30', 'sampai' => '2026-06-01'], ['dari' => ['2026-06-01'], 'sampai' => '2026-06-30']] as $query) {
            $this->get(route('projects.reports.sheet', [$this->project, 'buku-material', ...$query]))->assertNotFound();
            $this->get(route('projects.reports.pdf', [$this->project, 'buku-material', 'internal', ...$query]))->assertNotFound();
            $this->get(route('projects.reports.index', [$this->project, 'laporan' => 'buku-material', ...$query]))->assertOk()->assertDontSee('Versi internal');
        }
    }

    public function test_the_version_is_chosen_only_after_the_report_is_prepared(): void
    {
        Livewire::actingAs($this->finance)->test(ReportIndex::class, ['project' => $this->project])
            ->assertDontSee('Versi internal')->assertDontSee('Versi eksternal')
            ->call('prepare')->assertHasErrors('report')
            ->set('report', 'buku-material')->set('from', '2026-06-01')->set('until', '2026-05-01')->call('prepare')->assertHasErrors('until')
            ->set('until', '2026-06-30')->call('prepare')
            ->assertRedirect(route('projects.reports.index', [$this->project, 'laporan' => 'buku-material', ...self::JUNE]));

        $this->get(route('projects.reports.index', [$this->project, 'laporan' => 'buku-material', ...self::JUNE]))
            ->assertOk()->assertSee('Versi internal')->assertSee('Versi eksternal');
    }

    public function test_a_report_can_cover_one_category_or_a_few_items_and_says_so(): void
    {
        $sand = Item::factory()->create(['name' => 'Pasir Beton']);
        ItemPrice::query()->create(['item_id' => $sand->id, 'price' => '1000', 'effective_from' => '2026-01-01']);
        $this->record(StockDocumentType::Opening, '8', '2026-06-02', $sand);
        $this->actingAs($this->finance);

        $byCategory = $this->textOf((string) $this->get(route('projects.reports.pdf', [$this->project, 'buku-material', 'eksternal', ...self::JUNE, 'kategori' => $sand->item_category_id]))->getContent());
        $bySearch = $this->textOf((string) $this->get(route('projects.reports.pdf', [$this->project, 'buku-material', 'eksternal', ...self::JUNE, 'barang' => 'semen']))->getContent());

        $this->assertStringContainsString("kategori {$sand->category->name}", $byCategory);
        $this->assertStringContainsString('Pasir Beton', $byCategory);
        $this->assertLacks(['Semen'], $byCategory);
        $this->assertStringContainsString('pencarian "semen"', $bySearch);
        $this->assertLacks(['Pasir'], $bySearch);
    }

    public function test_a_period_with_too_many_rows_fits_in_excel_but_not_in_a_pdf(): void
    {
        $movement = (array) DB::table('stock_movements')->where('quantity_out', 30)->first();
        unset($movement['id']);
        DB::table('stock_movements')->insert(array_fill(0, 150, $movement));

        foreach (range(1, 5) as $_) {
            DB::table('stock_movements')->insert(array_fill(0, 120, $movement));
        }

        $this->actingAs($this->finance)->get(route('projects.reports.index', [$this->project, 'laporan' => 'buku-material', ...self::JUNE]))
            ->assertOk()->assertSee('Terlalu banyak baris untuk satu PDF')->assertSee('Unduh Excel')->assertDontSee('Buka PDF')->assertDontSee('Terbitkan PDF');
        $this->get(route('projects.reports.pdf', [$this->project, 'buku-material', 'internal', ...self::JUNE]))->assertRedirect();
        $this->assertSame(756, $this->sheet('buku-material', $this->finance)->getHighestRow());
    }

    public function test_the_stock_book_links_to_its_printed_version_with_the_same_filter(): void
    {
        $url = route('projects.reports.index', [$this->project, 'laporan' => 'buku-material', ...self::JUNE, 'barang' => 'semen']);

        $this->actingAs($this->keeper)->get(route('material.ledger', [$this->project, ...self::JUNE, 'cari' => 'semen']))->assertOk()->assertSee($url);
        $this->actingAs($this->memberOf($this->project, DefaultRole::SiteSupervisor))->get(route('material.ledger', $this->project))->assertOk()->assertDontSee('Cetak atau Excel');
    }

    public function test_an_empty_period_offers_nothing_to_print(): void
    {
        $empty = ['dari' => '2026-01-01', 'sampai' => '2026-01-31'];

        $this->actingAs($this->finance)->get(route('projects.reports.index', [$this->project, 'laporan' => 'buku-material', ...$empty]))
            ->assertOk()->assertSee('Tidak ada catatan pada periode ini.')->assertDontSee('Buka PDF')->assertDontSee('Unduh Excel')->assertDontSee('Terbitkan PDF');
    }
}
