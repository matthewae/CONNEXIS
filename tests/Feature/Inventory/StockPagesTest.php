<?php

namespace Tests\Feature\Inventory;

use App\Core\Access\DefaultRole;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemPrice;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Inventory\Actions\RecordStockDocument;
use App\Modules\Inventory\Livewire\DocumentForm;
use App\Modules\Inventory\Livewire\DocumentShow;
use App\Modules\Inventory\Livewire\StockIndex;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\StockDocumentStatus;
use App\Modules\Inventory\StockDocumentType;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class StockPagesTest extends TestCase
{
    private Project $project;

    private User $keeper;

    private Item $cement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->withModules()->create();
        $this->keeper = $this->memberOf($this->project, DefaultRole::WarehouseOfficer);
        $this->cement = Item::factory()->create(['name' => 'Semen Portland', 'code' => 'MAT-0001']);
        ItemPrice::query()->create(['item_id' => $this->cement->id, 'price' => '61234', 'effective_from' => today()->subYear()]);
    }

    private function open(string $quantity = '10', ?Warehouse $warehouse = null, ?User $user = null): StockDocument
    {
        return app(RecordStockDocument::class)->handle($user ?? $this->keeper, $this->project, StockDocumentType::Opening, [
            'warehouse_id' => $warehouse?->id, 'destination_warehouse_id' => null, 'occurred_on' => today()->toDateString(),
            'work_area' => null, 'received_by' => null, 'reason' => null,
        ], [['item_id' => $this->cement->id, 'unit_id' => $this->cement->unit_id, 'quantity' => $quantity, 'notes' => null]]);
    }

    private function fillForm(string $type, string $quantity = '4'): Testable
    {
        return Livewire::actingAs($this->keeper)->test(DocumentForm::class, ['project' => $this->project, 'type' => $type])
            ->set('lines', [['key' => 'a', 'item_id' => (string) $this->cement->id, 'unit_id' => (string) $this->cement->unit_id, 'quantity' => $quantity, 'unit_price' => '', 'notes' => '']]);
    }

    public function test_the_first_opening_stock_creates_the_warehouse_of_the_project(): void
    {
        $this->fillForm('stok-awal', '12,5')->call('save')->assertHasNoErrors()->assertRedirect();

        $document = StockDocument::query()->sole();
        $this->assertSame(['Gudang proyek', StockDocumentStatus::Recorded], [$document->warehouse->name, $document->status]);
        $this->assertStringContainsString('/SA/', $document->number);
        $this->assertSame('12.5000', StockBalance::query()->sole()->quantity);
    }

    public function test_goods_that_leave_need_a_purpose(): void
    {
        $this->open();

        $this->fillForm('keluar')->call('save')->assertHasErrors(['work_area' => 'required']);
        $this->fillForm('keluar')->set('work_area', 'Kolom lantai 2')->call('save')->assertHasNoErrors()->assertRedirect();

        $this->assertSame('6.0000', StockBalance::query()->sole()->quantity);
    }

    #[TestWith(['quantity', '0'])]
    #[TestWith(['quantity', 'banyak'])]
    #[TestWith(['quantity', '1,23456'])]
    #[TestWith(['item_id', ''])]
    public function test_a_line_with_unusable_input_is_refused(string $field, string $value): void
    {
        $this->open();

        $this->fillForm('keluar')->set('work_area', 'Kolom')->set("lines.0.{$field}", $value)->call('save')->assertHasErrors("lines.0.{$field}");
    }

    public function test_a_count_of_zero_is_allowed_and_asks_for_approval(): void
    {
        $this->open();
        $this->memberOf($this->project, DefaultRole::ProjectManager);

        $this->fillForm('cocokkan', '0')->set('reason', 'Hitung akhir bulan')->call('save')->assertHasNoErrors()->assertRedirect();

        $this->assertSame(StockDocumentStatus::Pending, StockDocument::query()->latest('id')->firstOrFail()->status);
    }

    public function test_a_transaction_dated_tomorrow_is_refused(): void
    {
        $this->fillForm('stok-awal')->set('occurred_on', today()->addDay()->toDateString())->call('save')->assertHasErrors('occurred_on');
    }

    #[TestWith(['kembali'])]
    #[TestWith(['lain'])]
    public function test_other_kinds_of_transactions_have_no_form(string $type): void
    {
        $this->actingAs($this->keeper)->get(route('inventory.documents.create', [$this->project, $type]))->assertNotFound();
    }

    public function test_the_value_of_stock_is_hidden_from_people_who_may_not_see_prices(): void
    {
        $this->open();
        $supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $finance = $this->memberOf($this->project, DefaultRole::FinanceOfficer);

        $this->actingAs($supervisor)->get(route('inventory.stock.index', $this->project))->assertOk()->assertSee('Semen Portland')->assertDontSee('612.340');
        $this->actingAs($finance)->get(route('inventory.stock.index', $this->project))->assertOk()->assertSee('612.340');
        $this->actingAs($supervisor)->get(route('inventory.documents.show', [$this->project, StockDocument::query()->sole()]))->assertOk()->assertDontSee('612.340');
        $this->actingAs($this->keeper)->get(route('inventory.documents.create', [$this->project, 'stok-awal']))->assertOk()->assertDontSee('61.234');
    }

    public function test_people_who_only_look_get_no_buttons_and_no_forms(): void
    {
        $this->open();
        $supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);

        $this->actingAs($supervisor)->get(route('inventory.stock.index', $this->project))->assertDontSee('Atur gudang')->assertDontSee('Transaksi lain');
        $this->actingAs($supervisor)->get(route('inventory.documents.create', [$this->project, 'keluar']))->assertForbidden();
    }

    public function test_stock_of_other_projects_and_of_the_central_warehouse_stays_out_of_sight(): void
    {
        $company = $this->userWithRole(DefaultRole::WarehouseOfficer);
        $central = Warehouse::factory()->central()->create(['name' => 'Gudang Induk']);
        $this->open('77', $central, $company);
        $other = Project::factory()->withModules()->create();

        $this->actingAs($this->keeper)->get(route('inventory.stock.index', $this->project))->assertOk()->assertDontSee('Gudang Induk')->assertDontSee('Semen Portland');
        $this->actingAs($company)->get(route('inventory.stock.index', $this->project))->assertSee('Gudang Induk')->assertSee('77');
        $this->actingAs($this->keeper)->get(route('inventory.stock.index', $other))->assertNotFound();
    }

    public function test_a_transaction_cannot_be_opened_through_another_project(): void
    {
        $document = $this->open();
        $other = Project::factory()->withModules()->create();
        $manager = $this->memberOf($other, DefaultRole::ProjectManager);

        $this->actingAs($manager)->get(route('inventory.documents.show', [$other, $document]))->assertNotFound();
    }

    public function test_a_minimum_marks_low_stock_and_can_be_filtered(): void
    {
        $this->open();
        $balance = StockBalance::query()->sole();

        Livewire::actingAs($this->keeper)->test(StockIndex::class, ['project' => $this->project])
            ->call('editMinimum', $balance->id)->set('minimum', '10')->call('saveMinimum')->assertHasNoErrors()
            ->assertSee('1 barang sudah mencapai batas paling sedikit')
            ->set('only_low', true)->assertSee('Semen Portland')
            ->call('editMinimum', $balance->id)->set('minimum', '')->call('saveMinimum')
            ->assertSee('Tidak ada barang yang cocok');

        $this->assertNull($balance->refresh()->minimum_quantity);
    }

    public function test_a_warehouse_with_goods_cannot_be_closed(): void
    {
        $warehouse = $this->open()->warehouse;

        Livewire::actingAs($this->keeper)->test(StockIndex::class, ['project' => $this->project])
            ->call('editWarehouse', $warehouse->id)->set('is_active', false)->call('saveWarehouse')
            ->assertDispatched('toast', fn (string $name, array $toast): bool => str_contains(json_encode($toast) ?: '', 'masih berisi barang'));

        $this->assertTrue($warehouse->refresh()->is_active);
    }

    public function test_someone_of_one_project_cannot_make_a_central_warehouse(): void
    {
        Livewire::actingAs($this->keeper)->test(StockIndex::class, ['project' => $this->project])
            ->call('createWarehouse')->set('name', 'Gudang Induk')->set('is_central', true)->call('saveWarehouse')
            ->assertForbidden();

        $this->assertSame(0, Warehouse::query()->count());
    }

    public function test_goods_come_back_through_the_page_of_their_issue(): void
    {
        $this->open();
        $this->fillForm('keluar')->set('work_area', 'Kolom')->call('save');
        $issue = StockDocument::query()->where('type', StockDocumentType::Issue)->sole();

        Livewire::actingAs($this->keeper)->test(DocumentShow::class, ['project' => $this->project, 'document' => $issue])
            ->assertSee('Catat barang kembali')
            ->assertDontSee('Batalkan transaksi ini')
            ->set("returned.{$issue->items->firstOrFail()->id}", '1,5')
            ->call('takeBack')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertSame('7.5000', StockBalance::query()->sole()->quantity);
    }
}
