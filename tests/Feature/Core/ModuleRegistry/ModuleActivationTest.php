<?php

namespace Tests\Feature\Core\ModuleRegistry;

use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use Tests\TestCase;

class ModuleActivationTest extends TestCase
{
    public function test_a_business_module_is_active_only_in_the_project_that_enabled_it(): void
    {
        [$withLogistics, $without] = Project::factory()->count(2)->create();
        $activation = $this->activation();

        $activation->setForProject($withLogistics, 'logistics', true);

        $this->assertTrue($activation->isActive('logistics', $withLogistics));
        $this->assertFalse($activation->isActive('logistics', $without));
    }

    public function test_supporting_modules_follow_the_business_modules_that_need_them(): void
    {
        $project = Project::factory()->create();
        $activation = $this->activation();

        $this->assertFalse($activation->isActive('inventory', $project));

        $activation->setForProject($project, 'material', true);
        $activation->setForProject($project, 'equipment', true);
        $activation->setForProject($project, 'material', false);

        $this->assertTrue($activation->isActive('inventory', $project));

        $activation->setForProject($project, 'equipment', false);

        $this->assertFalse($activation->isActive('inventory', $project));
        $this->assertFalse($activation->isActive('procurement', $project));
    }

    public function test_supporting_modules_cannot_be_switched_by_hand(): void
    {
        $this->expectException(BusinessRuleViolation::class);

        $this->activation()->setForProject(Project::factory()->create(), 'inventory', true);
    }

    public function test_a_module_disabled_for_the_company_is_inactive_everywhere_and_returns_when_enabled(): void
    {
        $project = Project::factory()->create();
        $activation = $this->activation();
        $activation->setForProject($project, 'logistics', true);

        $activation->setForCompany('logistics', false);
        $this->assertFalse($activation->isActive('logistics', $project));

        $activation->setForCompany('logistics', true);
        $this->assertTrue($activation->isActive('logistics', $project));
    }

    public function test_a_module_disabled_for_the_company_cannot_be_enabled_in_a_project(): void
    {
        $activation = $this->activation();
        $activation->setForCompany('logistics', false);

        $this->expectException(BusinessRuleViolation::class);

        $activation->setForProject(Project::factory()->create(), 'logistics', true);
    }

    private function activation(): ModuleActivation
    {
        return $this->app->make(ModuleActivation::class);
    }
}
