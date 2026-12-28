<?php

namespace Tests\Feature\Equipment;

use App\Core\Access\DefaultRole;
use App\Core\Audit\Models\AuditLog;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Costing\Models\ChargeEntry;
use App\Core\Costing\Models\CostEntry;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectStatus;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\Actions\RecordMovement;
use App\Modules\Equipment\Actions\RecordUsage;
use App\Modules\Equipment\Actions\SetEquipmentRate;
use App\Modules\Equipment\EquipmentModule;
use App\Modules\Equipment\Livewire\RateIndex;
use App\Modules\Equipment\Livewire\UsageDay;
use App\Modules\Equipment\Models\EquipmentRate;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\Models\EquipmentUsage;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\RentalStatus;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Equipment\UsageChange;
use App\Modules\Equipment\UsageEntry;
use App\Modules\Equipment\UsageState;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class UsageTest extends TestCase
{
    private Project $project;

    private User $supervisor;

    private User $finance;

    private Item $mixer;

    private EquipmentUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->withModules()->create();
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->finance = $this->userWithRole(DefaultRole::FinanceOfficer);
        $this->mixer = Item::factory()->create(['name' => 'Molen beton', 'tracking' => ItemTracking::Unit]);
        $this->unit = EquipmentUnit::factory()->in($this->project)->create(['item_id' => $this->mixer->id]);
    }

    private function record(?UsageEntry $entry, ?UsageEntry $before = null, ?User $user = null, ?Carbon $on = null, ?EquipmentUnit $unit = null, ?Project $project = null): int
    {
        return app(RecordUsage::class)->handle($user ?? $this->supervisor, $project ?? $this->project, $on ?? today(), [
            new UsageChange(($unit ?? $this->unit)->id, $before, $entry),
        ]);
    }

    private function rate(string $rate, RateBasis $basis = RateBasis::Day, ?Carbon $from = null, ?Project $project = null, ?User $user = null): int
    {
        return app(SetEquipmentRate::class)->handle($user ?? $this->finance, $this->mixer, $rate, $basis, $from ?? today()->subMonth(), $project);
    }

    private function cost(): string
    {
        return number_format((float) CostEntry::query()->where('module', EquipmentModule::KEY)->sum('total_cost'), 2, '.', '');
    }

    public function test_working_days_cost_the_internal_rate_and_the_client_price_follows(): void
    {
        PricingRule::query()->create(['module' => EquipmentModule::KEY, 'method' => PricingMethod::Percentage, 'value' => '20', 'effective_from' => today()->subMonth()]);
        $this->rate('250000');

        $this->record(new UsageEntry(UsageState::Used));

        $cost = CostEntry::query()->sole();
        $this->assertSame(['Molen beton, hari', '1.0000', '250000.00', $this->mixer->id], [$cost->description, $cost->quantity, $cost->total_cost, $cost->item_id]);
        $this->assertSame('300000.00', ChargeEntry::query()->sole()->total_price);
    }

    public function test_a_correction_replaces_the_cost_and_leaves_a_trace(): void
    {
        $this->rate('250000');
        $this->record(new UsageEntry(UsageState::Used));

        $this->record(new UsageEntry(UsageState::HalfDay, notes: 'Hujan siang'), before: new UsageEntry(UsageState::Used));
        $this->assertSame('125000.00', $this->cost());

        $this->record(new UsageEntry(UsageState::Broken), before: new UsageEntry(UsageState::HalfDay, notes: 'Hujan siang'));
        $this->assertSame('0.00', $this->cost());

        $this->record(null, before: new UsageEntry(UsageState::Broken));
        $this->assertSame([0, '0.00'], [EquipmentUsage::query()->count(), $this->cost()]);
        $logs = AuditLog::query()->where('subject_type', 'equipment_usage')->orderBy('id')->get();
        $this->assertSame(['updated', 'updated', 'deleted'], $logs->pluck('action')->all());
        $this->assertEquals(['usage' => 'Setengah hari', 'notes' => 'Hujan siang'], $logs->first()->after);
    }

    public function test_equipment_with_a_rate_per_hour_costs_its_hours(): void
    {
        $this->rate('80000', RateBasis::Hour);

        $this->assertThrows(fn () => $this->record(new UsageEntry(UsageState::Used)), BusinessRuleViolation::class, 'Isi jam pakainya');
        $this->record(new UsageEntry(UsageState::Used, '6.5'));

        $this->assertSame('520000.00', $this->cost());
    }

    public function test_days_without_a_rate_wait_for_it_and_are_calculated_once(): void
    {
        foreach ([3, 2, 1] as $days) {
            $this->record(new UsageEntry(UsageState::Used), on: today()->subDays($days));
        }
        $this->assertSame('0.00', $this->cost());

        $this->assertSame(2, $this->rate('100000', from: today()->subDays(2)));
        $this->assertSame('200000.00', $this->cost());
        $this->assertSame(1, $this->rate('90000', from: today()->subDays(3)));

        $this->assertSame('290000.00', $this->cost());
        $this->assertSame(0, $this->rate('95000', from: today()->subDays(3)));
    }

    public function test_a_new_rate_does_not_change_days_that_were_calculated(): void
    {
        $this->rate('100000');
        $this->record(new UsageEntry(UsageState::Used), on: today()->subDay());
        $this->rate('150000', from: today()->subDay());

        $this->record(new UsageEntry(UsageState::Used));
        $this->record(new UsageEntry(UsageState::HalfDay), before: new UsageEntry(UsageState::Used), on: today()->subDay());

        $this->assertSame('200000.00', $this->cost());
    }

    public function test_a_rate_for_one_project_wins_there(): void
    {
        $other = EquipmentUnit::factory()->in($elsewhere = Project::factory()->withModules()->create())->create(['item_id' => $this->mixer->id]);
        $this->rate('100000');
        $this->rate('70000', project: $this->project);

        $this->record(new UsageEntry(UsageState::Used));
        $this->record(new UsageEntry(UsageState::Used), user: $this->userWithRole(DefaultRole::EquipmentOfficer), unit: $other, project: $elsewhere);

        $this->assertSame(['70000.00', '100000.00'], CostEntry::query()->orderBy('id')->pluck('total_cost')->all());
    }

    public function test_rented_equipment_costs_its_rent_and_not_its_usage(): void
    {
        $rental = EquipmentRental::factory()->for($this->project)->status(RentalStatus::Running)->withLine($this->mixer)->create();
        $rented = EquipmentUnit::factory()->in($this->project)->rented($rental->items()->sole())->create();
        $this->rate('100000');

        $this->record(new UsageEntry(UsageState::Used), unit: $rented);

        $this->assertSame('0.00', $this->cost());
        $this->assertSame(0, $this->rate('120000'));
    }

    public function test_nobody_overwrites_what_someone_else_just_saved(): void
    {
        $this->record(new UsageEntry(UsageState::Idle));

        $this->assertThrows(fn () => $this->record(new UsageEntry(UsageState::Used)), BusinessRuleViolation::class, 'baru saja disimpan orang lain');
        $this->assertSame(0, $this->record(new UsageEntry(UsageState::Idle)));
    }

    public function test_a_unit_cannot_work_more_than_one_day_in_two_projects(): void
    {
        $other = Project::factory()->withModules()->create();
        $this->unit->stays()->create(['project_id' => $other->id, 'starts_on' => today(), 'opened_by' => $this->unit->movementItems()->sole()->equipment_movement_id]);
        $this->record(new UsageEntry(UsageState::HalfDay));
        $officer = $this->userWithRole(DefaultRole::EquipmentOfficer);

        $this->assertThrows(fn () => $this->record(new UsageEntry(UsageState::Used), user: $officer, project: $other), BusinessRuleViolation::class, 'proyek lain');
        $this->assertSame(1, $this->record(new UsageEntry(UsageState::HalfDay), user: $officer, project: $other));
    }

    public function test_a_unit_that_is_away_for_repair_did_not_work(): void
    {
        $this->rate('250000');
        $repair = fn (MovementType $type, Carbon $on) => app(RecordMovement::class)->handle($this->supervisor, $type, $this->project, ['moved_on' => $on, 'notes' => 'Mesin mati'], [
            ['unit_id' => $this->unit->id, 'condition' => UnitCondition::Good, 'notes' => null],
        ]);
        $repair(MovementType::Repair, today()->subDays(3));

        $this->assertThrows(fn () => $this->record(new UsageEntry(UsageState::Used)), BusinessRuleViolation::class, 'sedang diperbaiki pada tanggal itu');
        $this->record(new UsageEntry(UsageState::Used), on: today()->subDays(3));
        $this->record(new UsageEntry(UsageState::Broken), on: today()->subDays(2));

        $repair(MovementType::Repaired, today()->subDay());
        $this->record(new UsageEntry(UsageState::Used), on: today()->subDay());
        $this->assertThrows(fn () => $this->record(new UsageEntry(UsageState::Used), before: new UsageEntry(UsageState::Broken), on: today()->subDays(2)), BusinessRuleViolation::class, 'sedang diperbaiki');
        $this->assertSame('500000.00', $this->cost());
    }

    public function test_usage_needs_the_unit_on_site_that_day_and_an_open_project(): void
    {
        $this->assertThrows(fn () => $this->record(new UsageEntry(UsageState::Used), user: $this->memberOf($this->project, DefaultRole::ProjectManager), on: today()->subMonths(2)), BusinessRuleViolation::class, 'tidak ada di proyek ini');
        $this->assertThrows(fn () => $this->record(new UsageEntry(UsageState::Used), on: today()->addDay()), BusinessRuleViolation::class);
        $this->assertThrows(fn () => $this->record(new UsageEntry(UsageState::Used), user: $this->memberOf($this->project, DefaultRole::WarehouseOfficer)), AuthorizationException::class);

        $this->project->update(['status' => ProjectStatus::Completed]);
        $this->assertThrows(fn () => $this->record(new UsageEntry(UsageState::Used)), BusinessRuleViolation::class, 'ditutup');
        $this->assertSame(0, EquipmentUsage::query()->count());
    }

    public function test_an_approver_changes_a_recent_day_too(): void
    {
        $this->assertSame(1, $this->record(new UsageEntry(UsageState::Used), user: $this->memberOf($this->project, DefaultRole::ProjectManager), on: today()->subDay()));
    }

    public function test_after_a_week_only_an_approver_changes_a_day(): void
    {
        $day = today()->subDays(8);

        $this->assertThrows(fn () => $this->record(new UsageEntry(UsageState::Used), on: $day), BusinessRuleViolation::class, 'batas perubahan');
        $this->assertSame(1, $this->record(new UsageEntry(UsageState::Used), on: today()->subDays(7)));
        $this->assertSame(1, $this->record(new UsageEntry(UsageState::Used), user: $this->memberOf($this->project, DefaultRole::ProjectManager), on: $day));
    }

    public function test_the_page_stores_what_was_filled_in(): void
    {
        $page = Livewire::actingAs($this->supervisor)->test(UsageDay::class, ['project' => $this->project, 'date' => today()->toDateString()])
            ->assertSee(['Molen beton', $this->unit->code]);
        $row = fn (?array $before, ?array $after): array => [['id' => $this->unit->id, 'before' => $before, 'after' => $after]];

        $page->call('save', $row(null, ['state' => 'used', 'hours' => '25', 'notes' => '']))
            ->assertReturned(fn (array $result): bool => isset($result['errors'][$this->unit->id]));
        $this->assertSame(0, EquipmentUsage::query()->count());

        $page->call('save', $row(null, ['state' => 'used', 'hours' => '7,5', 'notes' => 'Cor lantai 2']))->assertReturned(['errors' => []]);

        $usage = EquipmentUsage::query()->sole();
        $this->assertSame([UsageState::Used, '7.50', 'Cor lantai 2'], [$usage->state, $usage->hours, $usage->notes]);
        $page->call('save', $row(['state' => 'used', 'hours' => '7,5', 'notes' => 'Cor lantai 2'], null));
        $this->assertSame(0, EquipmentUsage::query()->count());
    }

    public function test_the_page_does_not_store_for_people_who_may_only_look(): void
    {
        Livewire::actingAs($this->memberOf($this->project, DefaultRole::WarehouseOfficer))
            ->test(UsageDay::class, ['project' => $this->project, 'date' => today()->toDateString()])
            ->assertDontSee('Simpan pemakaian')
            ->call('save', [['id' => $this->unit->id, 'before' => null, 'after' => ['state' => 'used', 'hours' => null, 'notes' => null]]])
            ->assertForbidden();

        $this->actingAs($this->supervisor)->get(route('equipment.usage.day', [$this->project, '2026-02-30']))->assertNotFound();
        $this->assertSame(0, EquipmentUsage::query()->count());
    }

    public function test_only_finance_sets_rates(): void
    {
        $manager = $this->memberOf($this->project, DefaultRole::ProjectManager);

        $this->assertThrows(fn () => $this->rate('1', user: $manager, project: $this->project), AuthorizationException::class);
        $this->actingAs($this->supervisor)->get(route('equipment.rates.index'))->assertForbidden();
        Livewire::actingAs($this->finance)->test(RateIndex::class)->assertSee('Molen beton')
            ->call('edit', $this->mixer->id)
            ->set(['rate' => '175.000', 'effective_from' => today()->addWeek()->toDateString()])->call('save')->assertHasNoErrors()->assertSee('175.000');

        $rate = EquipmentRate::query()->sole();
        $this->assertSame(['175000.00', RateBasis::Day, true], [$rate->rate, $rate->rate_basis, $rate->isScheduled()]);
        Livewire::actingAs($this->finance)->test(RateIndex::class)->call('cancel', $rate->id);
        $this->assertSame(0, EquipmentRate::query()->count());
    }

    public function test_a_rate_that_applies_already_cannot_be_deleted(): void
    {
        $this->rate('100000');

        $this->assertThrows(fn () => app(SetEquipmentRate::class)->cancel($this->finance, EquipmentRate::query()->sole()), BusinessRuleViolation::class);
    }
}
