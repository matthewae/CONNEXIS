<?php

namespace Tests\Feature\Core\Projects;

use App\Core\Access\DefaultRole;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\Actions\CreateProject;
use App\Core\Projects\Actions\DeleteClient;
use App\Core\Projects\ContractContext;
use App\Core\Projects\Models\Client;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectStatus;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\TestCase;

class ProjectManagementTest extends TestCase
{
    public function test_a_new_project_starts_with_the_modules_the_company_uses(): void
    {
        $activation = $this->app->make(ModuleActivation::class);
        $activation->setForCompany('logistics', false);

        $project = $this->create($this->userWithRole(DefaultRole::CompanyAdministrator));

        $this->assertSame('PRJ-001', $project->code);
        $this->assertEqualsCanonicalizing(
            ['material', 'workforce', 'equipment', 'procurement', 'inventory'],
            array_keys($activation->activeModules($project)),
        );
    }

    public function test_a_project_role_is_not_enough_to_create_projects(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->create($this->memberOf(Project::factory()->create(), DefaultRole::ProjectManager));
    }

    public function test_a_client_with_projects_cannot_be_deleted(): void
    {
        $client = Client::factory()->has(Project::factory())->create();

        $this->expectException(BusinessRuleViolation::class);

        $this->app->make(DeleteClient::class)->handle($client);
    }

    public function test_a_project_address_works_in_lower_case(): void
    {
        $project = Project::factory()->create(['code' => 'PRJ-009']);

        $this->actingAs($this->userWithRole(DefaultRole::ProjectManager))
            ->get('/proyek/prj-009')
            ->assertOk()
            ->assertSee($project->name);
    }

    public function test_a_project_the_employee_is_not_part_of_looks_like_it_does_not_exist(): void
    {
        $project = Project::factory()->create();
        $outsider = $this->memberOf(Project::factory()->create(), DefaultRole::ProjectManager);

        $this->actingAs($outsider)->get("/proyek/{$project->code}")->assertNotFound();
        $this->actingAs($outsider)->get('/proyek/TIDAK-ADA')->assertNotFound();
    }

    private function create(User $actor): Project
    {
        return $this->app->make(CreateProject::class)->handle($actor, [
            'code' => 'prj-001',
            'name' => 'Pembangunan Gedung Serbaguna',
            'client_id' => Client::factory()->create()->id,
            'contract_context' => ContractContext::Private,
            'starts_on' => '2027-01-04',
            'status' => ProjectStatus::Planned,
        ]);
    }
}
