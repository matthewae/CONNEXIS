<?php

namespace Tests\Feature\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Audit\Models\AuditLog;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\Actions\SaveWorker;
use App\Modules\Workforce\Actions\SetWorkerRate;
use App\Modules\Workforce\Livewire\PositionIndex;
use App\Modules\Workforce\Livewire\WorkerForm;
use App\Modules\Workforce\Livewire\WorkerIndex;
use App\Modules\Workforce\Livewire\WorkerShow;
use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\Models\ProjectWorker;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Models\WorkerIdentity;
use App\Modules\Workforce\Models\WorkerRate;
use App\Modules\Workforce\Queries\WorkerRates;
use App\Modules\Workforce\WorkerClass;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class WorkerTest extends TestCase
{
    private Project $project;

    private User $administrator;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->withModules()->create();
        $this->administrator = $this->userWithRole(DefaultRole::WorkforceAdministrator);
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
    }

    private function fillForm(User $user): Testable
    {
        return Livewire::actingAs($user)->test(WorkerForm::class)
            ->set('name', 'Budi Santoso')
            ->set('class', WorkerClass::External->value)
            ->set('position_id', (string) Position::query()->where('name', 'Tukang batu')->value('id'))
            ->set('phone', '0812 3456 7890');
    }

    public function test_the_office_registers_a_worker_with_everything_at_once(): void
    {
        $this->fillForm($this->administrator)
            ->set('project_id', (string) $this->project->id)
            ->set('starts_on', '2026-12-01')
            ->set('identity_number', '9999 0101 0190 0001')
            ->set('daily_rate', '150.000')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $worker = Worker::query()->with('identity', 'rates', 'crews', 'position')->sole();
        $this->assertSame(['PK-0001', 'Budi Santoso', WorkerClass::External, 'Tukang batu'], [$worker->code, $worker->name, $worker->class, $worker->position->name]);
        $this->assertSame('9999010101900001', $worker->identity?->identity_number);
        $this->assertSame(['150000.00', null, '2026-12-01'], [$worker->rates->sole()->daily_rate, $worker->rates->sole()->project_id, $worker->rates->sole()->effective_from->toDateString()]);
        $this->assertSame([$this->project->id, '2026-12-01'], [$worker->crews->sole()->project_id, $worker->crews->sole()->joined_on->toDateString()]);
    }

    public function test_a_supervisor_registers_workers_only_for_an_own_project_and_without_a_wage(): void
    {
        $foreign = Project::factory()->withModules()->create();
        $form = $this->fillForm($this->supervisor)->assertDontSee('Tarif harian');

        // With one project there is nothing to choose.
        $form->assertSet('project_id', (string) $this->project->id)
            ->set('project_id', '')->call('save')->assertHasErrors(['project_id' => 'required'])
            ->set('project_id', (string) $foreign->id)->call('save')->assertHasErrors(['project_id'])
            ->set('project_id', (string) $this->project->id)->set('daily_rate', '900.000')->call('save')->assertHasNoErrors();

        $this->assertDatabaseCount(Worker::class, 1);
        $this->assertDatabaseEmpty(WorkerRate::class);
    }

    public function test_people_without_the_permission_cannot_register_workers(): void
    {
        $finance = $this->memberOf($this->project, DefaultRole::FinanceOfficer);

        $this->actingAs($finance)->get(route('workforce.workers.create'))->assertForbidden();

        $this->expectException(AuthorizationException::class);
        app(SaveWorker::class)->register($finance, ['name' => 'X', 'class' => 'internal', 'position_id' => 1, 'phone' => null, 'notes' => null], $this->project, today());
    }

    public function test_the_same_name_is_asked_about_before_it_is_registered_twice(): void
    {
        $existing = Worker::factory()->create(['name' => 'BUDI SANTOSO']);

        $form = $this->fillForm($this->administrator)->call('save')->assertNoRedirect()->assertSee("Nama ini sudah terdaftar: BUDI SANTOSO ({$existing->code})");
        $this->assertDatabaseCount(Worker::class, 1);

        $form->set('is_namesake', true)->call('save')->assertRedirect();
        $this->assertDatabaseCount(Worker::class, 2);
    }

    public function test_an_identity_number_belongs_to_one_worker(): void
    {
        $existing = Worker::factory()->create(['name' => 'Slamet']);
        WorkerIdentity::query()->create(['worker_id' => $existing->id, 'identity_number' => '9999010101900001', 'identity_hash' => WorkerIdentity::hashOf('9999010101900001')]);

        $this->fillForm($this->administrator)
            ->set('identity_number', '9999010101900001')
            ->call('save')
            ->assertDispatched('toast', type: 'error', message: "NIK ini sudah terdaftar atas nama Slamet ({$existing->code}). Pakai data pekerja itu, jangan daftarkan dua kali.")
            ->set('identity_number', '12345')
            ->call('save')
            ->assertHasErrors(['identity_number' => 'digits']);

        $this->assertDatabaseCount(Worker::class, 1);
        $this->assertDatabaseCount(WorkerIdentity::class, 1);
    }

    public function test_a_project_role_shows_only_the_workers_of_that_project(): void
    {
        $own = Worker::factory()->onCrewOf($this->project)->create(['name' => 'Orang Sendiri']);
        $foreign = Worker::factory()->onCrewOf(Project::factory()->withModules()->create())->create(['name' => 'Orang Lain']);

        Livewire::actingAs($this->supervisor)->test(WorkerIndex::class)->assertSee('Orang Sendiri')->assertDontSee('Orang Lain');
        Livewire::actingAs($this->administrator)->test(WorkerIndex::class)->assertSee('Orang Sendiri')->assertSee('Orang Lain');

        $this->actingAs($this->supervisor)->get(route('workforce.workers.show', $own))->assertOk();
        $this->actingAs($this->supervisor)->get(route('workforce.workers.show', $foreign))->assertNotFound();
        $this->actingAs($this->supervisor)->get(route('workforce.workers.edit', $foreign))->assertForbidden();
    }

    public function test_the_list_can_be_narrowed_down(): void
    {
        Worker::factory()->internal()->create(['name' => 'Agus', 'phone' => '0811']);
        Worker::factory()->onCrewOf($this->project)->create(['name' => 'Bambang']);
        Worker::factory()->inactive()->create(['name' => 'Cahyo']);

        Livewire::actingAs($this->administrator)->test(WorkerIndex::class)
            ->assertSee('Agus')->assertSee('Bambang')->assertDontSee('Cahyo')
            ->set('search', '0811')->assertSee('Agus')->assertDontSee('Bambang')
            ->set('search', '')->set('class', 'internal')->assertSee('Agus')->assertDontSee('Bambang')
            ->set('class', '')->set('project', (string) $this->project->id)->assertDontSee('Agus')->assertSee('Bambang')
            ->call('clearFilters')->set('with_inactive', true)->assertSee('Cahyo');
    }

    public function test_wages_are_shown_only_with_the_wage_permission(): void
    {
        $worker = Worker::factory()->onCrewOf($this->project)->earning('150000')->create();
        $equipment = $this->memberOf($this->project, DefaultRole::EquipmentOfficer);

        $this->actingAs($this->supervisor)->get(route('workforce.workers.show', $worker))->assertSee('Rp150.000');
        $this->actingAs($this->supervisor)->get(route('workforce.crew.index', $this->project))->assertSee('Rp150.000');
        $this->actingAs($equipment)->get(route('workforce.workers.index'))->assertForbidden();

        Role::fromDefault(DefaultRole::ProjectManager)->revokePermissionTo('workforce.payroll.view');
        $viewer = $this->memberOf($this->project, DefaultRole::ProjectManager);
        foreach ([route('workforce.workers.index'), route('workforce.workers.show', $worker)] as $url) {
            $this->actingAs($viewer)->get($url)->assertOk()->assertDontSee('150.000')->assertDontSee('Tarif harian');
        }
    }

    public function test_a_new_rate_leaves_older_days_alone_and_a_project_rate_wins(): void
    {
        $worker = Worker::factory()->onCrewOf($this->project)->earning('150000')->create();
        $set = app(SetWorkerRate::class);
        $set->handle($this->administrator, $worker, '170000', today()->addWeek());
        $set->handle($this->administrator, $worker, '200000', today()->subDay(), $this->project);
        $rates = app(WorkerRates::class);

        $this->assertSame([$worker->id => '150000.00'], $rates->on(today(), [$worker->id]));
        $this->assertSame([$worker->id => '170000.00'], $rates->on(today()->addWeek(), [$worker->id]));
        $this->assertSame([$worker->id => '150000.00'], $rates->on(today()->subDays(2), [$worker->id], $this->project));
        $this->assertSame([$worker->id => '200000.00'], $rates->on(today()->addMonth(), [$worker->id], $this->project));
        $this->assertSame([], $rates->on(today()->subYears(2), [$worker->id]));
    }

    public function test_only_the_wage_administrator_changes_rates_and_every_change_is_recorded(): void
    {
        $worker = Worker::factory()->onCrewOf($this->project)->create();

        Livewire::actingAs($this->administrator)->test(WorkerShow::class, ['worker' => $worker])
            ->set('daily_rate', '175.000')->set('effective_from', today()->addDay()->toDateString())
            ->call('saveRate')->assertHasNoErrors();
        $rate = WorkerRate::query()->sole();
        $this->assertDatabaseHas(AuditLog::class, ['subject_type' => 'worker_rate', 'action' => 'created', 'visible_with' => 'workforce.payroll.view']);

        Livewire::actingAs($this->administrator)->test(WorkerShow::class, ['worker' => $worker])->call('cancelRate', $rate->id);
        $this->assertModelMissing($rate);

        Livewire::actingAs($this->supervisor)->test(WorkerShow::class, ['worker' => $worker])
            ->set('daily_rate', '999.000')->call('saveRate')->assertForbidden();
        $this->assertDatabaseEmpty(WorkerRate::class);
    }

    public function test_a_rate_that_already_applies_cannot_be_removed(): void
    {
        $worker = Worker::factory()->earning('150000')->create();

        $this->expectException(BusinessRuleViolation::class);

        app(SetWorkerRate::class)->cancel($this->administrator, $worker->rates()->sole());
    }

    public function test_an_inactive_worker_leaves_every_crew(): void
    {
        $worker = Worker::factory()->onCrewOf($this->project)->create();

        Livewire::actingAs($this->supervisor)->test(WorkerShow::class, ['worker' => $worker])->call('setActive', false)->assertForbidden();
        Livewire::actingAs($this->administrator)->test(WorkerShow::class, ['worker' => $worker])->call('setActive', false)->assertRedirect();

        $this->assertFalse($worker->refresh()->is_active);
        // Without attendance there is nothing to remember.
        $this->assertDatabaseEmpty(ProjectWorker::class);
    }

    public function test_positions_in_use_are_kept(): void
    {
        $used = Position::factory()->create();
        Worker::factory()->for($used)->create();
        $unused = Position::factory()->create();

        $page = Livewire::actingAs($this->administrator)->test(PositionIndex::class);
        $page->call('delete', $used->id)->assertDispatched('toast', type: 'error');
        $page->call('delete', $unused->id)->assertDispatched('toast', type: 'success');
        $page->call('create')->set('name', 'Tukang keramik')->call('save')->assertHasNoErrors();
        $page->call('create')->set('name', 'Tukang keramik')->call('save')->assertHasErrors(['name' => 'unique']);

        $this->assertModelExists($used);
        $this->assertModelMissing($unused);
        Livewire::actingAs($this->supervisor)->test(PositionIndex::class)->assertSee('Tukang keramik')->call('create')->assertForbidden();
    }

    public function test_the_pages_close_when_the_module_is_switched_off(): void
    {
        $this->app->make(ModuleActivation::class)->setForCompany('workforce', false);

        $this->actingAs($this->administrator)->get(route('workforce.workers.index'))->assertNotFound();
        $this->actingAs($this->administrator)->get('/')->assertOk()->assertDontSee(route('workforce.workers.index'));
    }
}
