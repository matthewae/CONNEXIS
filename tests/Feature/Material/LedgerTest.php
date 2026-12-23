<?php

namespace Tests\Feature\Material;

use App\Core\Access\DefaultRole;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemPrice;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Inventory\Actions\RecordStockDocument;
use App\Modules\Inventory\Contracts\LedgerFilter;
use App\Modules\Inventory\Contracts\StockLedger;
use App\Modules\Inventory\Models\StockDocument;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\StockDocumentType;
use App\Modules\Material\Livewire\Ledger;
use Livewire\Livewire;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    private Project $project;

    private User $keeper;

    private Item $cement;

    private Item $sand;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-20');
        $this->project = Project::factory()->withModules()->create();
        $this->keeper = $this->memberOf($this->project, DefaultRole::WarehouseOfficer);
        $this->warehouse = Warehouse::factory()->for($this->project)->create(['name' => 'Gudang A']);
        [$this->cement, $this->sand] = [Item::factory()->create(['name' => 'Semen Portland', 'code' => 'MAT-0001']), Item::factory()->create(['name' => 'Pasir Beton', 'code' => 'MAT-0002'])];

        foreach ([$this->cement, $this->sand] as $item) {
            ItemPrice::query()->create(['item_id' => $item->id, 'price' => '54321', 'effective_from' => '2026-01-01']);
        }
    }

    private function record(StockDocumentType $type, string $quantity, string $on, ?Item $item = null, ?Warehouse $destination = null, ?User $user = null, ?Warehouse $warehouse = null): StockDocument
    {
        $item ??= $this->cement;

        return app(RecordStockDocument::class)->handle($user ?? $this->keeper, $this->project, $type, [
            'warehouse_id' => ($warehouse ?? $this->warehouse)->id, 'destination_warehouse_id' => $destination?->id, 'occurred_on' => $on,
            'work_area' => 'Kolom lantai 2', 'received_by' => null, 'reason' => null,
        ], [['item_id' => $item->id, 'unit_id' => $item->unit_id, 'quantity' => $quantity, 'notes' => null]]);
    }

    /**
     * @return list<array{string, float, float, float}>
     */
    private function rows(LedgerFilter $filter): array
    {
        return array_values(app(StockLedger::class)->volumes($filter)->get()
            ->map(fn (object $row): array => [substr($row->occurred_on, 0, 10), (float) $row->quantity_in, (float) $row->quantity_out, (float) $row->remaining])->all());
    }

    public function test_the_remaining_stock_follows_the_dates_of_the_transactions(): void
    {
        $this->record(StockDocumentType::Opening, '100', '2026-06-01');
        $this->record(StockDocumentType::Issue, '30', '2026-06-10');
        $this->record(StockDocumentType::Issue, '20', '2026-06-05');

        $this->assertSame([
            ['2026-06-01', 100.0, 0.0, 100.0],
            ['2026-06-05', 0.0, 20.0, 80.0],
            ['2026-06-10', 0.0, 30.0, 50.0],
        ], $this->rows(new LedgerFilter([$this->warehouse->id])));
    }

    public function test_a_period_still_counts_what_happened_before_it(): void
    {
        $this->record(StockDocumentType::Opening, '100', '2026-06-01');
        $this->record(StockDocumentType::Issue, '30', '2026-06-10');
        $this->record(StockDocumentType::Issue, '5', '2026-06-11');

        $this->assertSame([['2026-06-10', 0.0, 30.0, 70.0]], $this->rows(new LedgerFilter([$this->warehouse->id], from: '2026-06-02', until: '2026-06-10')));
    }

    public function test_the_page_shows_the_book_without_any_cost(): void
    {
        $issue = $this->record(StockDocumentType::Opening, '100', '2026-06-01') ? $this->record(StockDocumentType::Issue, '30', '2026-06-10') : null;

        $this->actingAs($this->keeper)->get(route('material.ledger', $this->project))
            ->assertOk()
            ->assertSeeInOrder(['Semen Portland', 'MAT-0001', '1 Jun 2026', '100', '10 Jun 2026', '30', '70'])
            ->assertSee('Barang keluar, Kolom lantai 2')
            ->assertSee($issue?->attachmentUrl())
            ->assertDontSee('54.321');
    }

    public function test_the_book_can_be_searched_and_filtered(): void
    {
        $this->record(StockDocumentType::Opening, '100', '2026-06-01');
        $this->record(StockDocumentType::Opening, '50', '2026-06-02', $this->sand);

        Livewire::actingAs($this->keeper)->test(Ledger::class, ['project' => $this->project])
            ->set('search', 'mat-0002')->call('filter')->assertSee('Pasir Beton')->assertDontSee('Semen Portland')
            ->call('clearFilters')->set('category', (string) $this->cement->item_category_id)->call('filter')->assertSee('Semen Portland')->assertDontSee('Pasir Beton')
            ->call('clearFilters')->set('from', '2026-06-02')->call('filter')->assertSee('Pasir Beton')->assertDontSee('Semen Portland')
            ->set('until', '2026-06-01')->call('filter')->assertHasErrors('until');
    }

    public function test_an_address_with_nonsense_dates_still_opens(): void
    {
        $this->actingAs($this->keeper)->get(route('material.ledger', ['project' => $this->project, 'dari' => "' OR 1=1", 'gudang' => 'x', 'kategori' => '-']))->assertOk();
    }

    public function test_central_stock_is_shown_only_when_someone_with_a_company_role_asks_for_it(): void
    {
        $company = $this->userWithRole(DefaultRole::WarehouseOfficer);
        $central = Warehouse::factory()->central()->create();
        $this->record(StockDocumentType::Opening, '77', '2026-06-01', user: $company, warehouse: $central);

        Livewire::actingAs($company)->test(Ledger::class, ['project' => $this->project])
            ->assertDontSee('Semen Portland')
            ->set('warehouse', (string) $central->id)->call('filter')->assertSee('Semen Portland');
        Livewire::actingAs($this->keeper)->test(Ledger::class, ['project' => $this->project])
            ->set('warehouse', (string) $central->id)->call('filter')->assertDontSee('Semen Portland');
    }

    public function test_goods_from_another_project_are_shown_without_a_link_that_would_be_refused(): void
    {
        $other = Project::factory()->withModules()->create();
        $destination = Warehouse::factory()->for($other)->create();
        $company = $this->userWithRole(DefaultRole::WarehouseOfficer);
        $this->record(StockDocumentType::Opening, '100', '2026-06-01');
        $transfer = $this->record(StockDocumentType::Transfer, '40', '2026-06-03', destination: $destination, user: $company);

        $this->actingAs($this->memberOf($other, DefaultRole::WarehouseOfficer))->get(route('material.ledger', $other))
            ->assertOk()->assertSee($transfer->number)->assertDontSee($transfer->attachmentUrl());
    }

    public function test_people_without_the_right_to_see_stock_cannot_open_the_book(): void
    {
        $this->actingAs($this->memberOf($this->project, DefaultRole::WorkforceAdministrator))->get(route('material.ledger', $this->project))->assertForbidden();
    }
}
