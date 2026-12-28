<?php

namespace Tests\Feature\Equipment;

use App\Core\Access\DefaultRole;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectStatus;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\Actions\CancelMovement;
use App\Modules\Equipment\Actions\RecordMovement;
use App\Modules\Equipment\Livewire\MovementForm;
use App\Modules\Equipment\Livewire\MovementIndex;
use App\Modules\Equipment\Livewire\MovementShow;
use App\Modules\Equipment\Livewire\SiteIndex;
use App\Modules\Equipment\Livewire\UnitIndex;
use App\Modules\Equipment\Livewire\UnitShow;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentStay;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\RentalStatus;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Equipment\UnitStatus;
use App\Modules\Equipment\UsageState;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ReadsPdf;
use Tests\TestCase;

class MovementTest extends TestCase
{
    use ReadsPdf;

    private Project $project;

    private User $officer;

    private User $supervisor;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->withModules()->create(['name' => 'Ruko Melati']);
        $this->officer = $this->userWithRole(DefaultRole::EquipmentOfficer);
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function move(MovementType $type, EquipmentUnit $unit, array $data = [], ?User $user = null, UnitCondition $condition = UnitCondition::Good): EquipmentMovement
    {
        return app(RecordMovement::class)->handle($user ?? $this->officer, $type, $unit->refresh()->project, [
            'moved_on' => today(), 'notes' => 'Keterangan', 'received_by' => 'Pak Darto', ...$data,
        ], [['unit_id' => $unit->id, 'condition' => $condition, 'notes' => null]]);
    }

    private function cancel(EquipmentMovement $movement, ?User $user = null): void
    {
        app(CancelMovement::class)->handle($user ?? $this->userWithRole(DefaultRole::ProjectManager), $movement, 'Salah pilih');
    }

    private function rentedUnit(): EquipmentUnit
    {
        $rental = EquipmentRental::factory()->for($this->project)->status(RentalStatus::Running)->withLine()->create();

        return EquipmentUnit::factory()->in($this->project)->rented($rental->items()->sole())->create();
    }

    public function test_a_unit_goes_from_the_store_to_a_project_to_a_user_and_all_the_way_back(): void
    {
        $unit = EquipmentUnit::factory()->create();

        $this->move(MovementType::Transfer, $unit, ['to_project_id' => $this->project->id, 'moved_on' => today()->subDays(5)]);
        $this->assertSame([$this->project->id, UnitStatus::Available], [$unit->refresh()->project_id, $unit->status]);

        $this->move(MovementType::Issue, $unit, ['due_on' => today()->subDay(), 'moved_on' => today()->subDays(4)], $this->supervisor);
        $this->assertSame([UnitStatus::InUse, 'Pak Darto', true], [$unit->refresh()->status, $unit->holder_name, $unit->isOverdue()]);

        $this->move(MovementType::Return, $unit, [], $this->supervisor, UnitCondition::LightDamage);
        $this->assertSame([UnitStatus::Available, null, UnitCondition::LightDamage], [$unit->refresh()->status, $unit->holder_name, $unit->condition]);

        $this->move(MovementType::Transfer, $unit, ['to_project_id' => null]);

        $this->assertNull($unit->refresh()->project_id);
        $stay = EquipmentStay::query()->sole();
        $this->assertSame([today()->subDays(5)->toDateString(), today()->toDateString()], [$stay->starts_on->toDateString(), $stay->ends_on->toDateString()]);
        Livewire::actingAs($this->officer)->test(UnitShow::class, ['unit' => $unit])
            ->assertSeeInOrder(['Pindah lokasi', 'Kembali dari pemakai', 'Kondisi berubah dari baik menjadi rusak ringan', 'Diserahkan ke pemakai', 'Pindah lokasi', 'Alat masuk']);
    }

    public function test_the_form_shows_units_that_fit_and_records_the_chosen_ones(): void
    {
        [$first, $second] = EquipmentUnit::factory()->count(2)->in($this->project)->create();
        $busy = EquipmentUnit::factory()->in($this->project)->create(['status' => UnitStatus::InUse]);
        $broken = EquipmentUnit::factory()->in($this->project)->create(['condition' => UnitCondition::HeavyDamage]);

        $form = Livewire::actingAs($this->supervisor)->withQueryParams(['alat' => $first->id])
            ->test(MovementForm::class, ['project' => $this->project, 'type' => 'serahkan'])
            ->assertSee([$first->code, $second->code])->assertDontSee($busy->code)->assertDontSee($broken->code)
            ->assertSet("rows.{$first->id}.selected", true)->assertSet("rows.{$second->id}.selected", false)
            ->assertSet('handed_by', $this->supervisor->name)
            ->call('save')->assertHasErrors('received_by');
        $form->set(['received_by' => 'Mandor Tejo', "rows.{$first->id}.condition" => 'light_damage'])->call('save')->assertHasNoErrors()->assertRedirect();

        $this->assertSame([UnitStatus::InUse, 'Mandor Tejo', UnitCondition::LightDamage], [$first->refresh()->status, $first->holder_name, $first->condition]);
        $this->assertSame(UnitStatus::Available, $second->refresh()->status);
    }

    public function test_the_form_needs_at_least_one_unit_and_a_reason_where_it_matters(): void
    {
        $unit = EquipmentUnit::factory()->in($this->project)->create();
        $form = Livewire::actingAs($this->supervisor)->test(MovementForm::class, ['project' => $this->project, 'type' => 'hilang']);

        $form->call('save')->assertHasErrors('notes');
        $form->set('notes', 'Tidak ada waktu dihitung')->call('save')->assertHasErrors('rows');
        $form->set("rows.{$unit->id}.selected", true)->call('save')->assertHasNoErrors();

        $this->assertSame([UnitStatus::Lost, $this->project->id], [$unit->refresh()->status, $unit->project_id]);
    }

    public function test_an_unknown_kind_of_movement_does_not_exist(): void
    {
        $this->actingAs($this->supervisor)->get(route('equipment.movements.create', [$this->project, 'masuk']))->assertNotFound();
        $this->actingAs($this->supervisor)->get(route('equipment.movements.create', [$this->project, 'apa-saja']))->assertNotFound();
    }

    public function test_a_unit_that_is_repaired_cannot_be_used_until_it_is_back(): void
    {
        $unit = EquipmentUnit::factory()->in($this->project)->create(['status' => UnitStatus::InUse, 'holder_name' => 'Pak Darto']);

        $this->move(MovementType::Repair, $unit, condition: UnitCondition::HeavyDamage);
        $this->assertSame([UnitStatus::InRepair, null], [$unit->refresh()->status, $unit->holder_name]);
        $this->assertThrows(fn () => $this->move(MovementType::Issue, $unit), BusinessRuleViolation::class);

        $this->move(MovementType::Repaired, $unit);
        $this->assertSame([UnitStatus::Available, UnitCondition::Good], [$unit->refresh()->status, $unit->condition]);
    }

    public function test_a_lost_unit_leaves_the_site_until_it_is_found(): void
    {
        $unit = EquipmentUnit::factory()->in($this->project)->create();

        $this->move(MovementType::Lost, $unit, ['moved_on' => today()->subDays(3)]);
        $this->assertSame(today()->subDays(3)->toDateString(), EquipmentStay::query()->sole()->ends_on->toDateString());

        $this->move(MovementType::Found, $unit);
        $this->assertSame(UnitStatus::Available, $unit->refresh()->status);
        $this->assertSame([today()->toDateString()], EquipmentStay::query()->whereNull('ends_on')->get()->map(fn (EquipmentStay $stay): string => $stay->starts_on->toDateString())->all());
    }

    public function test_only_an_approver_removes_a_unit_from_the_list(): void
    {
        $unit = EquipmentUnit::factory()->in($this->project)->create();

        $this->assertThrows(fn () => $this->move(MovementType::Dispose, $unit), AuthorizationException::class);
        $this->move(MovementType::Dispose, $unit, user: $this->manager);

        $this->assertSame([UnitStatus::Disposed, null], [$unit->refresh()->status, $unit->project_id]);
    }

    public function test_rented_units_go_back_to_the_vendor_and_nowhere_else(): void
    {
        $unit = $this->rentedUnit();

        $this->assertThrows(fn () => $this->move(MovementType::Transfer, $unit, ['to_project_id' => null]), BusinessRuleViolation::class);
        $this->assertThrows(fn () => $this->move(MovementType::Dispose, $unit, user: $this->manager), BusinessRuleViolation::class);
        $this->move(MovementType::ReturnToVendor, $unit);
        $this->assertSame(UnitStatus::Returned, $unit->refresh()->status);

        $owned = EquipmentUnit::factory()->in($this->project)->create();
        $this->assertThrows(fn () => $this->move(MovementType::ReturnToVendor, $owned), BusinessRuleViolation::class);
    }

    public function test_a_rented_unit_that_stays_lost_can_leave_the_list(): void
    {
        $unit = $this->rentedUnit();
        $this->move(MovementType::Lost, $unit);
        $this->move(MovementType::Dispose, $unit, user: $this->manager);

        $this->assertSame(UnitStatus::Disposed, $unit->refresh()->status);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function impossibleTransfers(): array
    {
        return [
            'to the same place' => [['to_project_id' => 'same'], 'Pilih tujuan yang berbeda'],
            'to a finished project' => [['to_project_id' => 'finished'], 'sudah selesai'],
            'tomorrow' => [['to_project_id' => null, 'moved_on' => 'tomorrow'], 'setelah hari ini'],
            'before it arrived' => [['to_project_id' => null, 'moved_on' => 'before'], 'tidak bisa lebih awal'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('impossibleTransfers')]
    public function test_impossible_transfers_are_refused(array $data, string $message): void
    {
        $unit = EquipmentUnit::factory()->in($this->project, today()->subDays(10))->create();
        $dates = ['tomorrow' => today()->addDay(), 'before' => today()->subDays(11)];
        $projects = ['same' => $this->project->id, 'finished' => Project::factory()->create(['status' => ProjectStatus::Completed])->id];

        $this->assertThrows(fn () => $this->move(MovementType::Transfer, $unit, [
            'to_project_id' => $projects[$data['to_project_id']] ?? null,
            'moved_on' => $dates[$data['moved_on'] ?? ''] ?? today(),
        ]), BusinessRuleViolation::class, $message);
        $this->assertSame($this->project->id, $unit->refresh()->project_id);
    }

    public function test_a_supervisor_cannot_send_to_a_project_that_is_not_his(): void
    {
        $unit = EquipmentUnit::factory()->in($this->project)->create();
        $other = Project::factory()->withModules()->create();

        $this->assertThrows(fn () => $this->move(MovementType::Transfer, $unit, ['to_project_id' => $other->id], $this->supervisor), BusinessRuleViolation::class);
        $this->move(MovementType::Transfer, $unit, ['to_project_id' => null], $this->supervisor);
        $this->assertThrows(fn () => $this->move(MovementType::Transfer, $unit, ['to_project_id' => $this->project->id], $this->supervisor), AuthorizationException::class);
    }

    public function test_a_unit_cannot_leave_before_the_last_day_it_worked(): void
    {
        $unit = EquipmentUnit::factory()->in($this->project)->create();
        EquipmentUsage::query()->create(['equipment_unit_id' => $unit->id, 'project_id' => $this->project->id, 'used_on' => today(), 'state' => UsageState::Used, 'created_by' => $this->officer->id]);

        $this->assertThrows(fn () => $this->move(MovementType::Transfer, $unit, ['to_project_id' => null, 'moved_on' => today()->subDay()]), BusinessRuleViolation::class, 'Pemakaian');
        $this->move(MovementType::Transfer, $unit, ['to_project_id' => null]);
        $this->assertNull($unit->refresh()->project_id);
    }

    public function test_cancelling_puts_everything_back(): void
    {
        $unit = EquipmentUnit::factory()->in($this->project)->create(['status' => UnitStatus::InUse, 'holder_name' => 'Pak Darto', 'due_on' => today()]);
        $movement = $this->move(MovementType::Lost, $unit);

        $this->assertThrows(fn () => $this->cancel($movement, $this->supervisor), AuthorizationException::class);
        Livewire::actingAs($this->manager)->test(MovementShow::class, ['project' => $this->project, 'movement' => $movement])
            ->call('cancel')->assertHasErrors('cancel_reason')
            ->set('cancel_reason', 'Ternyata di gudang')->call('cancel')->assertRedirect();

        $unit->refresh();
        $this->assertSame([UnitStatus::InUse, 'Pak Darto', today()->toDateString()], [$unit->status, $unit->holder_name, $unit->due_on->toDateString()]);
        $this->assertNull(EquipmentStay::query()->sole()->ends_on);
        $this->assertTrue($movement->refresh()->isCancelled());
        $this->assertThrows(fn () => $this->cancel($movement), BusinessRuleViolation::class);
    }

    public function test_only_the_latest_movement_can_be_cancelled(): void
    {
        $unit = EquipmentUnit::factory()->create();
        $sent = $this->move(MovementType::Transfer, $unit, ['to_project_id' => $this->project->id]);
        $issued = $this->move(MovementType::Issue, $unit);

        $this->assertThrows(fn () => $this->cancel($sent), BusinessRuleViolation::class, $issued->number);
        $this->cancel($issued);
        $this->cancel($sent);

        $this->assertNull($unit->refresh()->project_id);
        $this->assertSame(0, EquipmentStay::query()->count());
    }

    public function test_an_arrival_cannot_be_cancelled_after_the_unit_worked(): void
    {
        $unit = EquipmentUnit::factory()->create();
        $sent = $this->move(MovementType::Transfer, $unit, ['to_project_id' => $this->project->id]);
        EquipmentUsage::query()->create(['equipment_unit_id' => $unit->id, 'project_id' => $this->project->id, 'used_on' => today(), 'state' => UsageState::Used, 'created_by' => $this->officer->id]);

        $this->assertThrows(fn () => $this->cancel($sent), BusinessRuleViolation::class, 'Pemakaian');
    }

    public function test_a_unit_that_was_registered_by_mistake_disappears_from_the_list(): void
    {
        $unit = EquipmentUnit::factory()->in($this->project)->create();
        $this->cancel(EquipmentMovement::query()->sole());

        $this->assertSame(UnitStatus::Cancelled, $unit->refresh()->status);
        Livewire::actingAs($this->officer)->test(UnitIndex::class)->assertDontSee($unit->code);
    }

    public function test_both_projects_can_read_a_transfer_and_others_cannot(): void
    {
        $destination = Project::factory()->withModules()->create(['name' => 'Gudang Kenanga']);
        $movement = $this->move(MovementType::Transfer, EquipmentUnit::factory()->in($this->project)->create(), ['to_project_id' => $destination->id]);
        $receiver = $this->memberOf($destination, DefaultRole::SiteSupervisor);
        $stranger = $this->memberOf(Project::factory()->withModules()->create(), DefaultRole::SiteSupervisor);

        $this->actingAs($this->supervisor)->get(route('equipment.movements.show', [$this->project, $movement]))->assertOk()->assertSee('Gudang Kenanga');
        $this->actingAs($receiver)->get(route('equipment.movements.show', [$destination, $movement]))->assertOk();
        $this->actingAs($receiver)->get(route('equipment.movements.show', [$this->project, $movement]))->assertNotFound();
        $this->actingAs($stranger)->get(route('equipment.store.movements.show', $movement))->assertNotFound();
        Livewire::actingAs($receiver)->test(MovementIndex::class, ['project' => $destination])->assertSee($movement->number);
    }

    public function test_the_handover_report_names_both_sides_and_no_price(): void
    {
        $unit = EquipmentUnit::factory()->in($this->project)->create(['acquisition_cost' => '18500000', 'serial_number' => 'SN-991']);
        $movement = $this->move(MovementType::Issue, $unit, ['handed_by' => 'Rina']);

        $response = $this->actingAs($this->supervisor)->get(route('equipment.movements.pdf', [$this->project, $movement]))->assertOk();
        $text = $this->textOf($response->getContent());

        foreach (['Berita acara serah terima alat', 'SN-991', 'Pak Darto', 'Rina', $unit->code] as $words) {
            $this->assertStringContainsString($words, $text);
        }

        $this->assertStringNotContainsString('18.500.000', $text);
        $this->cancel($movement);
        $this->get(route('equipment.movements.pdf', [$this->project, $movement]))->assertNotFound();
    }

    public function test_the_store_page_prints_too(): void
    {
        $movement = $this->move(MovementType::Repair, EquipmentUnit::factory()->create());

        $this->actingAs($this->officer)->get(route('equipment.store.movements.show', $movement))->assertOk();
        $this->actingAs($this->officer)->get(route('equipment.store.movements.pdf', $movement))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_the_project_page_warns_about_late_returns_and_missing_usage(): void
    {
        EquipmentUnit::factory()->in($this->project)->create(['status' => UnitStatus::InUse, 'holder_name' => 'Pak Darto', 'due_on' => today()->subDay()]);

        Livewire::actingAs($this->supervisor)->test(SiteIndex::class, ['project' => $this->project])
            ->assertSee(['1 alat terlambat dikembalikan', 'Pak Darto', '1 belum diisi', 'Terima dari pemakai'])
            ->assertDontSee('Hapus dari daftar');
    }
}
