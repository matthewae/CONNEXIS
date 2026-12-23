<?php

namespace Tests\Feature\Core\ModuleRegistry;

use App\Core\Access\Actions\SynchronizeAccess;
use App\Core\Access\DefaultRole;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Tests\Fixtures\Modules\Sample\SampleModule;
use Tests\TestCase;

class ModuleRoutesTest extends TestCase
{
    /**
     * Install the sample module the same way a real one is installed: by listing it in the configuration.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../../../../bootstrap/app.php';
        $app->beforeBootstrapping(
            RegisterProviders::class,
            fn (Application $app) => $app->make(Repository::class)->push('modules.installed', SampleModule::class),
        );
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->make(SynchronizeAccess::class)->handle();
    }

    public function test_an_active_module_opens_for_a_member_with_permission(): void
    {
        $project = $this->projectWithSampleModule();

        $this->actingAs($this->memberOf($project, DefaultRole::SiteSupervisor))
            ->get("/proyek/{$project->code}/contoh")
            ->assertOk()
            ->assertSee('Isi modul contoh '.$project->code);
    }

    public function test_an_inactive_module_returns_404(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->memberOf($project, DefaultRole::SiteSupervisor))
            ->get("/proyek/{$project->code}/contoh")
            ->assertNotFound();
    }

    public function test_a_member_without_the_permission_receives_403(): void
    {
        $project = $this->projectWithSampleModule();

        $this->actingAs($this->memberOf($project, DefaultRole::WarehouseOfficer))
            ->get("/proyek/{$project->code}/contoh")
            ->assertForbidden();
    }

    public function test_an_employee_of_another_project_receives_404(): void
    {
        $project = $this->projectWithSampleModule();
        $outsider = $this->memberOf(Project::factory()->create(), DefaultRole::SiteSupervisor);

        $this->actingAs($outsider)->get("/proyek/{$project->code}/contoh")->assertNotFound();
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $project = $this->projectWithSampleModule();

        $this->get("/proyek/{$project->code}/contoh")->assertRedirect('/masuk');
    }

    public function test_the_menu_appears_only_when_the_module_is_active_and_permitted(): void
    {
        $project = $this->projectWithSampleModule();
        $supervisor = $this->memberOf($project, DefaultRole::SiteSupervisor);

        $this->assertMenuVisibility($supervisor, $project, visible: true);
        $this->assertMenuVisibility($this->memberOf($project, DefaultRole::WarehouseOfficer), $project, visible: false);

        $this->app->make(ModuleActivation::class)->setForProject($project, 'sample', false);

        $this->assertMenuVisibility($supervisor, $project, visible: false);
    }

    private function assertMenuVisibility(User $user, Project $project, bool $visible): void
    {
        $response = $this->actingAs($user)->get("/proyek/{$project->code}")->assertOk();

        $visible ? $response->assertSee('Menu contoh') : $response->assertDontSee('Menu contoh');
    }

    private function projectWithSampleModule(): Project
    {
        $project = Project::factory()->create();
        $this->app->make(ModuleActivation::class)->setForProject($project, 'sample', true);

        return $project;
    }
}
