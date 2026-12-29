<?php

namespace Tests\Feature\Equipment;

use App\Core\Access\DefaultRole;
use App\Core\Audit\Models\AuditLog;
use App\Core\Catalog\Actions\SaveItem;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectStatus;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\Actions\ChangeUnit;
use App\Modules\Equipment\Livewire\UnitForm;
use App\Modules\Equipment\Livewire\UnitIndex;
use App\Modules\Equipment\Livewire\UnitShow;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentStay;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Equipment\UnitStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Tests\TestCase;

class UnitTest extends TestCase
{
    private Project $project;

    private User $officer;

    private Item $mixer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->withModules()->create(['name' => 'Ruko Melati']);
        $this->officer = $this->userWithRole(DefaultRole::EquipmentOfficer);
        $this->mixer = Item::factory()->create(['name' => 'Molen beton', 'tracking' => ItemTracking::Unit]);
    }

    public function test_every_piece_gets_a_code_and_a_history_of_its_own(): void
    {
        Livewire::actingAs($this->officer)->test(UnitForm::class)
            ->set([
                'item_id' => (string) $this->mixer->id, 'place' => (string) $this->project->id, 'count' => '3',
                'serial_numbers' => "SN-1\n\nSN-2", 'condition' => 'light_damage', 'description' => 'Tiger 350 L',
            ])
            ->call('save')->assertHasNoErrors()->assertRedirect();

        $units = EquipmentUnit::query()->orderBy('id')->get();
        $this->assertCount(3, $units->pluck('code')->unique());
        $this->assertSame(['SN-1', 'SN-2', null], $units->pluck('serial_number')->all());
        $this->assertTrue($units->every(fn (EquipmentUnit $unit): bool => $unit->ownership === Ownership::Owned
            && $unit->status === UnitStatus::Available && $unit->condition === UnitCondition::LightDamage && $unit->project_id === $this->project->id));
        $this->assertSame(MovementType::Register, EquipmentMovement::query()->sole()->type);
        $this->assertSame(3, EquipmentStay::query()->whereBelongsTo($this->project)->whereNull('ends_on')->count());
    }

    public function test_more_serial_numbers_than_units_are_refused(): void
    {
        Livewire::actingAs($this->officer)->test(UnitForm::class)
            ->set(['item_id' => (string) $this->mixer->id, 'count' => '1', 'serial_numbers' => "SN-1\nSN-2"])
            ->call('save')->assertHasErrors('serial_numbers');

        $this->assertSame(0, EquipmentUnit::query()->count());
    }

    public function test_goods_that_are_counted_by_quantity_do_not_become_units(): void
    {
        $nails = Item::factory()->create(['name' => 'Paku']);

        Livewire::actingAs($this->officer)->test(UnitForm::class)
            ->assertDontSee('Paku')
            ->set('item_id', (string) $nails->id)
            ->call('save')->assertDispatched('toast', type: 'error');

        $this->assertSame(0, EquipmentUnit::query()->count());
    }

    public function test_a_supervisor_registers_only_in_his_own_projects(): void
    {
        $supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $other = Project::factory()->withModules()->create(['name' => 'Gudang Kenanga']);
        $form = Livewire::actingAs($supervisor)->test(UnitForm::class)->assertSee('Ruko Melati')->assertDontSee('Gudang Kenanga');

        $form->set(['item_id' => (string) $this->mixer->id, 'place' => UnitIndex::STORE])->call('save')->assertForbidden();
        Livewire::actingAs($supervisor)->test(UnitForm::class)
            ->set(['item_id' => (string) $this->mixer->id, 'place' => (string) $other->id])->call('save')->assertNotFound();

        $this->assertSame(0, EquipmentUnit::query()->count());
    }

    public function test_a_finished_project_receives_no_equipment(): void
    {
        $this->project->update(['status' => ProjectStatus::Completed]);

        Livewire::actingAs($this->officer)->test(UnitForm::class)
            ->set(['item_id' => (string) $this->mixer->id, 'place' => (string) $this->project->id])
            ->call('save');

        $this->assertSame(0, EquipmentUnit::query()->count());
    }

    public function test_project_members_see_the_store_and_what_was_in_their_project(): void
    {
        $supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $here = EquipmentUnit::factory()->in($this->project)->create();
        $store = EquipmentUnit::factory()->create();
        $elsewhere = EquipmentUnit::factory()->in(Project::factory()->withModules()->create())->create();

        Livewire::actingAs($supervisor)->test(UnitIndex::class)->assertSee([$here->code, $store->code])->assertDontSee($elsewhere->code);
        $this->actingAs($supervisor)->get(route('equipment.units.show', $here))->assertOk();
        $this->actingAs($supervisor)->get(route('equipment.units.show', $elsewhere))->assertNotFound();
        $this->actingAs($this->userWithRole(DefaultRole::WorkforceAdministrator))->get(route('equipment.units.index'))->assertForbidden();
    }

    public function test_the_list_is_filtered_by_words_place_status_and_ownership(): void
    {
        $mixer = EquipmentUnit::factory()->in($this->project)->create(['item_id' => $this->mixer->id, 'holder_name' => 'Pak Darto', 'status' => UnitStatus::InUse]);
        $drill = EquipmentUnit::factory()->create(['serial_number' => 'BOR-77']);
        $gone = EquipmentUnit::factory()->create(['status' => UnitStatus::Disposed]);
        $page = fn (array $filters) => Livewire::actingAs($this->officer)->test(UnitIndex::class)->set($filters)->call('filter');

        $page([])->assertSee([$mixer->code, $drill->code])->assertDontSee($gone->code);
        $page(['search' => 'darto'])->assertSee($mixer->code)->assertDontSee($drill->code);
        $page(['search' => 'bor-77'])->assertSee($drill->code)->assertDontSee($mixer->code);
        $page(['place' => UnitIndex::STORE])->assertSee($drill->code)->assertDontSee($mixer->code);
        $page(['place' => (string) $this->project->id])->assertSee($mixer->code)->assertDontSee($drill->code);
        $page(['status' => 'disposed'])->assertSee($gone->code)->assertDontSee($drill->code);
        $page(['ownership' => 'rented'])->assertSee('Tidak ada alat yang cocok');
    }

    public function test_only_people_with_internal_prices_of_the_company_see_and_change_what_a_unit_cost(): void
    {
        $unit = EquipmentUnit::factory()->in($this->project)->create(['acquisition_cost' => '18500000']);
        $manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $finance = $this->userWithRole(DefaultRole::FinanceOfficer);

        foreach ([$this->officer, $manager] as $user) {
            Livewire::actingAs($user)->test(UnitShow::class, ['unit' => $unit])->assertDontSee('18.500.000')->assertDontSee('Harga perolehan');
            $this->assertThrows(fn () => app(ChangeUnit::class)->cost($user, $unit, '1'), AuthorizationException::class);
        }

        Livewire::actingAs($finance)->test(UnitShow::class, ['unit' => $unit])->assertSee('Rp18.500.000')
            ->set('acquisition_cost', '17.000.000')->call('saveCost')->assertHasNoErrors()->assertSee('Rp17.000.000');

        $this->assertSame('17000000.00', $unit->refresh()->acquisition_cost);
        $log = AuditLog::query()->where('subject_type', 'equipment_unit')->latest('id')->firstOrFail();
        $this->assertSame('internal-prices.view', $log->visible_with);
        $this->assertStringContainsString('18.500.000', json_encode($log->before));
    }

    public function test_a_unit_that_is_registered_by_someone_without_prices_gets_no_cost(): void
    {
        Livewire::actingAs($this->officer)->test(UnitForm::class)
            ->assertDontSee('Harga perolehan')
            ->set(['item_id' => (string) $this->mixer->id, 'acquisition_cost' => '5.000.000'])->call('save');

        $this->assertNull(EquipmentUnit::query()->sole()->acquisition_cost);
    }

    public function test_the_data_of_a_unit_can_be_corrected_and_the_change_is_recorded(): void
    {
        $unit = EquipmentUnit::factory()->create(['serial_number' => 'LAMA']);

        Livewire::actingAs($this->officer)->test(UnitShow::class, ['unit' => $unit])
            ->set(['serial_number' => 'BARU', 'notes' => 'Kunci di laci'])->call('save')->assertHasNoErrors();

        $this->assertSame(['BARU', 'Kunci di laci'], [$unit->refresh()->serial_number, $unit->notes]);
        $this->assertTrue(AuditLog::query()->where('subject_type', 'equipment_unit')->where('action', 'updated')->exists());
        $this->assertThrows(
            fn () => app(ChangeUnit::class)->handle($this->memberOf($this->project, DefaultRole::ProjectManager), $unit, ['serial_number' => null, 'description' => null, 'notes' => null]),
            AuthorizationException::class,
        );
    }

    public function test_an_item_with_units_keeps_its_way_of_counting(): void
    {
        EquipmentUnit::factory()->create(['item_id' => $this->mixer->id]);

        $this->assertThrows(fn () => app(SaveItem::class)->handle($this->mixer->refresh(), [
            'code' => $this->mixer->code, 'name' => $this->mixer->name, 'item_category_id' => $this->mixer->item_category_id, 'unit_id' => $this->mixer->unit_id,
            'tracking' => ItemTracking::Quantity->value, 'specification' => null, 'is_active' => true,
        ], []), BusinessRuleViolation::class);
    }
}
