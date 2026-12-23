<?php

namespace Tests\Feature\Core\Projects;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Projects\Actions\AssignProjectMember;
use App\Core\Projects\Actions\RemoveProjectMember;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectMember;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\TestCase;

class ProjectMembershipTest extends TestCase
{
    public function test_assigning_and_removing_a_member_opens_and_closes_the_project(): void
    {
        $project = Project::factory()->create();
        $manager = $this->memberOf($project, DefaultRole::ProjectManager);
        $employee = User::factory()->create();

        $member = $this->assign($manager, $project, $employee, DefaultRole::WarehouseOfficer);
        $this->assertTrue($employee->can('inventory.manage', $project));

        $this->app->make(RemoveProjectMember::class)->handle($manager, $member);
        $this->assertFalse($employee->can('inventory.manage', $project));
    }

    public function test_the_same_role_cannot_be_assigned_twice(): void
    {
        $project = Project::factory()->create();
        $administrator = $this->userWithRole(DefaultRole::CompanyAdministrator);
        $employee = $this->memberOf($project, DefaultRole::WarehouseOfficer);

        $this->expectException(BusinessRuleViolation::class);

        $this->assign($administrator, $project, $employee, DefaultRole::WarehouseOfficer);
    }

    public function test_company_roles_cannot_be_assigned_inside_a_project(): void
    {
        $this->expectException(BusinessRuleViolation::class);

        $this->assign(
            $this->userWithRole(DefaultRole::CompanyAdministrator),
            Project::factory()->create(),
            User::factory()->create(),
            DefaultRole::CompanyAdministrator,
        );
    }

    public function test_a_deactivated_account_cannot_be_assigned(): void
    {
        $this->expectException(BusinessRuleViolation::class);

        $this->assign(
            $this->userWithRole(DefaultRole::CompanyAdministrator),
            Project::factory()->create(),
            User::factory()->inactive()->create(),
            DefaultRole::WarehouseOfficer,
        );
    }

    public function test_a_project_manager_cannot_widen_their_own_access(): void
    {
        $project = Project::factory()->create();
        $manager = $this->memberOf($project, DefaultRole::ProjectManager);

        $this->expectException(BusinessRuleViolation::class);

        $this->assign($manager, $project, $manager, DefaultRole::FinanceOfficer);
    }

    public function test_a_member_without_authority_cannot_assign_anyone(): void
    {
        $project = Project::factory()->create();

        $this->expectException(AuthorizationException::class);

        $this->assign($this->memberOf($project, DefaultRole::SiteSupervisor), $project, User::factory()->create(), DefaultRole::WarehouseOfficer);
    }

    public function test_a_project_manager_cannot_remove_members_of_another_project(): void
    {
        $manager = $this->memberOf(Project::factory()->create(), DefaultRole::ProjectManager);
        $elsewhere = ProjectMember::factory()->create();

        try {
            $this->app->make(RemoveProjectMember::class)->handle($manager, $elsewhere);
            $this->fail('Penghapusan ini seharusnya ditolak.');
        } catch (AuthorizationException) {
            $this->assertModelExists($elsewhere);
        }
    }

    private function assign(User $actor, Project $project, User $user, DefaultRole $role): ProjectMember
    {
        return $this->app->make(AssignProjectMember::class)->handle($actor, $project, $user, Role::fromDefault($role));
    }
}
