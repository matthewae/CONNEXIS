<?php

namespace Tests\Feature\Core\Catalog;

use App\Core\Access\DefaultRole;
use App\Core\Audit\Models\AuditLog;
use App\Core\Catalog\Actions\SetItemPrice;
use App\Core\Catalog\ItemKind;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Livewire\CatalogLists;
use App\Core\Catalog\Livewire\ItemForm;
use App\Core\Catalog\Livewire\ItemIndex;
use App\Core\Catalog\Livewire\ItemShow;
use App\Core\Catalog\Livewire\VendorIndex;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemCategory;
use App\Core\Catalog\Models\ItemPrice;
use App\Core\Catalog\Models\Unit;
use App\Core\Catalog\Models\Vendor;
use App\Core\Catalog\VendorType;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    private function price(Item $item, string $price, string $from, ?Vendor $vendor = null, ?Project $project = null): ItemPrice
    {
        return ItemPrice::query()->create(['item_id' => $item->id, 'price' => $price, 'effective_from' => $from, 'vendor_id' => $vendor?->id, 'project_id' => $project?->id]);
    }

    public function test_a_role_in_one_project_is_enough_to_read_the_catalog_but_not_to_change_it(): void
    {
        $item = Item::factory()->create();
        $warehouse = $this->memberOf(Project::factory()->create(), DefaultRole::WarehouseOfficer);
        $procurement = $this->memberOf(Project::factory()->create(), DefaultRole::ProcurementOfficer);

        foreach (['/katalog', "/katalog/barang/{$item->id}", '/katalog/kategori-satuan', '/vendor'] as $path) {
            $this->actingAs($warehouse)->get($path)->assertOk();
            $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
        }

        $this->actingAs($procurement)->get('/katalog/barang/baru')->assertForbidden();
        Livewire::actingAs($procurement)->test(VendorIndex::class)->call('create')->assertForbidden();
        Livewire::actingAs($procurement)->test(CatalogLists::class)->call('deleteUnit', Unit::query()->firstOrFail()->id)->assertForbidden();
    }

    public function test_a_new_item_gets_a_code_and_its_purchase_units(): void
    {
        $category = ItemCategory::factory()->create(['kind' => ItemKind::MainMaterial]);
        $kilogram = Unit::query()->where('symbol', 'kg')->firstOrFail();
        $bag = Unit::query()->where('symbol', 'sak')->firstOrFail();

        Livewire::actingAs($this->userWithRole(DefaultRole::ProcurementOfficer))->test(ItemForm::class)
            ->set(['name' => 'Semen Portland', 'item_category_id' => (string) $category->id, 'unit_id' => (string) $kilogram->id])
            ->call('addConversion')
            ->set(['conversions.0.unit_id' => (string) $bag->id, 'conversions.0.factor' => '50'])
            ->call('save')->assertHasNoErrors()->assertRedirect();

        $item = Item::query()->firstOrFail();
        $this->assertSame('MAT-0001', $item->code);
        $this->assertSame('50.0000', $item->conversions()->firstOrFail()->factor);
        $this->assertSame(['1 sak = 50 kg'], AuditLog::query()->where('action', 'updated')->firstOrFail()->after['conversions']);
    }

    public function test_an_automatic_code_skips_one_that_was_typed_by_hand(): void
    {
        Item::factory()->create(['code' => 'ALT-0001']);

        Livewire::actingAs($this->userWithRole(DefaultRole::ProcurementOfficer))->test(ItemForm::class)
            ->set(['name' => 'Molen', 'item_category_id' => (string) ItemCategory::factory()->equipment()->create()->id, 'unit_id' => (string) Unit::query()->firstOrFail()->id, 'tracking' => ItemTracking::Unit->value])
            ->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('items', ['name' => 'Molen', 'code' => 'ALT-0002', 'tracking' => 'unit']);
    }

    public function test_a_purchase_unit_cannot_repeat_or_equal_the_base_unit(): void
    {
        $item = Item::factory()->create();
        $other = Unit::factory()->create();

        Livewire::actingAs($this->userWithRole(DefaultRole::ProcurementOfficer))->test(ItemForm::class, ['item' => $item])
            ->set('conversions', [['unit_id' => (string) $item->unit_id, 'factor' => '10']])
            ->call('save')->assertHasErrors('conversions.0.unit_id')
            ->set('conversions', [['unit_id' => (string) $other->id, 'factor' => '10'], ['unit_id' => (string) $other->id, 'factor' => '20']])
            ->call('save')->assertHasErrors('conversions.1.unit_id')
            ->set('conversions', [['unit_id' => (string) $other->id, 'factor' => '0']])
            ->call('save')->assertHasErrors('conversions.0.factor');
    }

    public function test_the_base_unit_is_fixed_once_an_item_has_a_price(): void
    {
        $item = Item::factory()->create();
        $this->price($item, '75000', '2026-01-01');

        Livewire::actingAs($this->userWithRole(DefaultRole::ProcurementOfficer))->test(ItemForm::class, ['item' => $item])
            ->set('unit_id', (string) Unit::factory()->create()->id)
            ->call('save')->assertNoRedirect();

        $this->assertSame($item->unit_id, $item->fresh()->unit_id);
    }

    public function test_items_can_be_searched_and_inactive_ones_are_hidden(): void
    {
        Item::factory()->create(['name' => 'Besi beton D13', 'specification' => 'SNI 2052']);
        Item::factory()->create(['name' => 'Cat tembok lama', 'is_active' => false]);

        Livewire::actingAs($this->userWithRole(DefaultRole::ProcurementOfficer))->test(ItemIndex::class)
            ->assertSee('Besi beton D13')->assertDontSee('Cat tembok lama')
            ->set('search', '2052')->call('filter')->assertSee('Besi beton D13')
            ->set(['search' => 'cat', 'with_inactive' => true])->call('filter')->assertSee('Cat tembok lama')->assertDontSee('Besi beton D13');
    }

    public function test_internal_prices_stay_hidden_without_permission(): void
    {
        $item = Item::factory()->create();
        $this->price($item, '75123', '2026-01-01');
        $project = Project::factory()->create();

        foreach ([DefaultRole::WarehouseOfficer, DefaultRole::SiteSupervisor, DefaultRole::LogisticsOfficer] as $role) {
            $this->actingAs($this->memberOf($project, $role))->get("/katalog/barang/{$item->id}")->assertOk()->assertDontSee('75.123')->assertDontSee('Harga acuan');
        }

        $this->actingAs($this->userWithRole(DefaultRole::FinanceOfficer))->get("/katalog/barang/{$item->id}")->assertSee('75.123');
    }

    public function test_a_project_manager_sees_general_prices_and_those_of_the_own_project(): void
    {
        $item = Item::factory()->create();
        $own = Project::factory()->create();
        $this->price($item, '70001', '2026-01-01');
        $this->price($item, '70002', '2026-01-01', project: $own);
        $this->price($item, '70003', '2026-01-01', project: Project::factory()->create());

        $this->actingAs($this->memberOf($own, DefaultRole::ProjectManager))->get("/katalog/barang/{$item->id}")
            ->assertSee('70.001')->assertSee('70.002')->assertDontSee('70.003')->assertDontSee('Simpan harga');
    }

    public function test_a_new_price_replaces_the_old_one_from_its_date_and_is_audited(): void
    {
        $this->travelTo('2026-12-23 08:00');
        $item = Item::factory()->create();
        $vendor = Vendor::factory()->create(['name' => 'TB Contoh Jaya']);
        $this->price($item, '70000', '2026-01-01', $vendor);

        Livewire::actingAs($this->userWithRole(DefaultRole::FinanceOfficer))->test(ItemShow::class, ['item' => $item])
            ->set(['price' => 'Rp 72.500', 'vendor_id' => (string) $vendor->id, 'effective_from' => '2026-12-23'])
            ->call('savePrice')->assertHasNoErrors()
            ->assertSeeInOrder(['Rp72.500', 'Berlaku', 'Rp70.000', 'Sudah diganti']);

        $log = AuditLog::query()->where('subject_type', 'item_price')->latest('id')->firstOrFail();
        $this->assertSame(['72500.00', 'TB Contoh Jaya', 'internal-prices.view'], [$log->after['price'], $log->after['vendor_id'], $log->visible_with]);
    }

    public function test_a_price_in_effect_cannot_be_removed(): void
    {
        $this->travelTo('2026-12-23 08:00');
        $item = Item::factory()->create();
        $current = $this->price($item, '70000', '2026-01-01');
        $scheduled = $this->price($item, '80000', '2027-01-01');

        Livewire::actingAs($this->userWithRole(DefaultRole::FinanceOfficer))->test(ItemShow::class, ['item' => $item])
            ->call('cancelPrice', $current->id)
            ->call('cancelPrice', $scheduled->id);

        $this->assertSame([$current->id], ItemPrice::query()->pluck('id')->all());
    }

    public function test_procurement_reads_prices_but_cannot_set_them(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->app->make(SetItemPrice::class)->handle($this->userWithRole(DefaultRole::ProcurementOfficer), Item::factory()->create(), '1000', today());
    }

    public function test_a_category_or_unit_in_use_cannot_be_deleted(): void
    {
        $item = Item::factory()->create();
        $unused = ItemCategory::factory()->create();

        Livewire::actingAs($this->userWithRole(DefaultRole::ProcurementOfficer))->test(CatalogLists::class)
            ->call('deleteCategory', $item->item_category_id)
            ->call('deleteUnit', $item->unit_id)
            ->call('deleteCategory', $unused->id);

        $this->assertModelExists($item->category);
        $this->assertModelExists($item->unit);
        $this->assertModelMissing($unused);
        $this->assertSame(1, AuditLog::query()->where('action', 'deleted')->count());
    }

    public function test_categories_and_units_can_be_added_and_renamed(): void
    {
        $page = Livewire::actingAs($this->userWithRole(DefaultRole::ProcurementOfficer))->test(CatalogLists::class);

        $page->call('createCategory')->set(['name' => 'Besi beton', 'kind' => 'main_material'])->call('saveCategory')->assertHasNoErrors();
        $page->call('createCategory')->set(['name' => 'Besi beton', 'kind' => 'main_material'])->call('saveCategory')->assertHasErrors('name');
        $page->call('editUnit', Unit::query()->where('symbol', 'rol')->firstOrFail()->id)->set('name', 'Gulung')->call('saveUnit')->assertHasNoErrors();

        $this->assertDatabaseHas('item_categories', ['name' => 'Besi beton']);
        $this->assertDatabaseHas('units', ['symbol' => 'rol', 'name' => 'Gulung']);
    }

    public function test_a_vendor_can_be_added_changed_and_deactivated(): void
    {
        $page = Livewire::actingAs($this->userWithRole(DefaultRole::ProcurementOfficer))->test(VendorIndex::class)
            ->call('create')->set(['name' => 'TB Contoh Jaya', 'type' => VendorType::Supplier->value, 'tax_number' => '01.234.567.8-901.000'])->call('save')->assertHasNoErrors();
        $vendor = Vendor::query()->firstOrFail();

        $page->call('edit', $vendor->id)->set(['phone' => '021 555 0199', 'is_active' => false])->call('save')->assertHasNoErrors()->assertSee('Nonaktif');

        $this->assertDatabaseHas('vendors', ['name' => 'TB Contoh Jaya', 'phone' => '021 555 0199', 'email' => null, 'is_active' => false]);
    }
}
