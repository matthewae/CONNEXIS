<?php

namespace Tests\Feature\Core\Projects;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\Livewire\ClientIndex;
use App\Core\Projects\Livewire\ProjectForm;
use App\Core\Projects\Livewire\ProjectIndex;
use App\Core\Projects\Livewire\ProjectShow;
use App\Core\Projects\Models\Client;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectMember;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectPagesTest extends TestCase
{
    public function test_a_client_is_added_changed_and_deleted(): void
    {
        $page = Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(ClientIndex::class);

        $page->call('create')
            ->set(['name' => 'PT Graha Contoh', 'type' => 'private'])
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('close-dialog');

        $client = Client::firstWhere('name', 'PT Graha Contoh');
        $this->assertNull($client->phone);

        $page->call('edit', $client->id)->set('phone', '021 555')->call('save')->assertHasNoErrors();
        $this->assertSame('021 555', $client->fresh()->phone);

        $page->call('delete', $client->id);
        $this->assertModelMissing($client);
    }

    public function test_client_names_are_unique_and_the_type_is_required(): void
    {
        Client::factory()->create(['name' => 'PT Graha Contoh']);

        Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(ClientIndex::class)
            ->call('create')
            ->set('name', 'PT Graha Contoh')
            ->call('save')
            ->assertHasErrors(['name' => 'unique', 'type' => 'required']);
    }

    public function test_deleting_a_client_in_use_shows_the_reason(): void
    {
        $client = Client::factory()->has(Project::factory())->create();

        Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(ClientIndex::class)
            ->call('delete', $client->id)
            ->assertDispatched('toast', type: 'error');

        $this->assertModelExists($client);
    }

    public function test_viewing_clients_does_not_allow_changing_them(): void
    {
        $client = Client::factory()->create();
        $this->actingAs($this->userWithRole(DefaultRole::FinanceOfficer));

        Livewire::test(ClientIndex::class)->call('edit', $client->id)->assertForbidden();
        Livewire::test(ClientIndex::class)->set(['name' => 'PT Selundupan', 'type' => 'private'])->call('save')->assertForbidden();
        Livewire::test(ClientIndex::class)->call('delete', $client->id)->assertForbidden();

        $this->assertSame([$client->id], Client::pluck('id')->all());
    }

    public function test_a_project_is_created_and_changed_through_the_form(): void
    {
        $administrator = $this->userWithRole(DefaultRole::CompanyAdministrator);
        $client = Client::factory()->create();

        Livewire::actingAs($administrator)->test(ProjectForm::class)
            ->set([
                'code' => 'ruko-2027', 'name' => 'Ruko Taman Sari', 'client_id' => (string) $client->id,
                'contract_context' => 'private', 'starts_on' => '2027-01-04',
            ])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect('/proyek/RUKO-2027');

        $project = Project::firstWhere('code', 'RUKO-2027');
        $this->assertNull($project->ends_on);
        $this->assertNull($project->contract_number);

        Livewire::actingAs($administrator)->test(ProjectForm::class, ['project' => $project])
            ->assertSet('starts_on', '2027-01-04')
            ->set('ends_on', '2027-06-30')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('2027-06-30', $project->fresh()->ends_on->toDateString());
    }

    public function test_project_codes_differing_only_in_letter_case_are_duplicates(): void
    {
        Project::factory()->create(['code' => 'RUKO-2027']);

        $page = Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(ProjectForm::class);

        $page->set('code', 'ruko-2027')->call('save')->assertHasErrors(['code' => 'unique']);
        $page->set('code', 'baru')->call('save')->assertHasErrors(['code' => 'not_in']);
        $page->set('code', 'RUKO/2027')->call('save')->assertHasErrors(['code' => 'regex']);
    }

    public function test_impossible_dates_and_reversed_schedules_are_rejected(): void
    {
        $page = Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(ProjectForm::class);

        $page->set('starts_on', '31/02/2027')->call('save')->assertHasErrors(['starts_on' => 'date_format']);
        $page->set(['starts_on' => '2027-06-30', 'ends_on' => '2027-01-04'])->call('save')->assertHasErrors(['ends_on' => 'after_or_equal']);
    }

    public function test_the_project_list_shows_only_what_the_employee_may_open(): void
    {
        $own = Project::factory()->create(['name' => 'Proyek Sendiri']);
        Project::factory()->create(['name' => 'Proyek Orang Lain']);

        Livewire::actingAs($this->memberOf($own, DefaultRole::SiteSupervisor))->test(ProjectIndex::class)
            ->assertSee('Proyek Sendiri')
            ->assertDontSee('Proyek Orang Lain')
            ->set('search', '%')
            ->call('filter')
            ->assertDontSee('Proyek Sendiri');
    }

    public function test_members_and_modules_are_managed_from_the_project_page(): void
    {
        $project = Project::factory()->create();
        $manager = $this->memberOf($project, DefaultRole::ProjectManager);
        $employee = User::factory()->create();

        $page = Livewire::actingAs($manager)->test(ProjectShow::class, ['project' => $project])
            ->set(['user_id' => (string) $employee->id, 'role_id' => (string) Role::fromDefault(DefaultRole::WarehouseOfficer)->id])
            ->call('assign')
            ->assertHasNoErrors()
            ->assertSee($employee->name);

        $page->call('toggleModule', 'logistics', true);
        $this->assertTrue($this->app->make(ModuleActivation::class)->isActive('logistics', $project));

        $page->call('remove', $project->members()->whereBelongsTo($employee)->value('id'));
        $this->assertFalse($project->members()->whereBelongsTo($employee)->exists());
    }

    public function test_a_member_without_authority_only_reads_the_project_page(): void
    {
        $project = Project::factory()->create();
        $supervisor = $this->memberOf($project, DefaultRole::SiteSupervisor);

        Livewire::actingAs($supervisor)->test(ProjectShow::class, ['project' => $project])
            ->assertDontSee('Tugaskan')
            ->call('toggleModule', 'logistics', true)
            ->assertForbidden();
    }

    public function test_a_member_of_another_project_cannot_be_removed_from_here(): void
    {
        $project = Project::factory()->create();
        $elsewhere = ProjectMember::factory()->create();

        Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(ProjectShow::class, ['project' => $project])
            ->call('remove', $elsewhere->id);

        $this->assertModelExists($elsewhere);
    }
}
