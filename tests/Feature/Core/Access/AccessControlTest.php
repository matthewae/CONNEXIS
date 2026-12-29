<?php

namespace Tests\Feature\Core\Access;

use App\Core\Access\AccessControl;
use App\Core\Access\DefaultRole;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectMember;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    public function test_a_company_role_applies_to_every_project(): void
    {
        $manager = $this->userWithRole(DefaultRole::ProjectManager);

        $this->assertTrue($manager->can('workforce.payroll.approve'));
        $this->assertTrue($manager->can('workforce.payroll.approve', Project::factory()->create()));
    }

    public function test_a_project_role_applies_only_to_that_project(): void
    {
        [$own, $other] = Project::factory()->count(2)->create();
        $manager = $this->memberOf($own, DefaultRole::ProjectManager);

        $this->assertTrue($manager->can('workforce.payroll.approve', $own));
        $this->assertFalse($manager->can('workforce.payroll.approve', $other));
        $this->assertFalse($manager->can('workforce.payroll.approve'));
    }

    public function test_several_roles_in_one_project_are_combined(): void
    {
        $project = Project::factory()->create();
        $user = $this->memberOf($project, DefaultRole::WarehouseOfficer);

        $this->assertFalse($user->can('logistics.manage', $project));

        ProjectMember::factory()->for($project)->for($user)->withRole(DefaultRole::LogisticsOfficer)->create();

        $this->assertTrue($user->can('logistics.manage', $project));
        $this->assertTrue($user->can('inventory.manage', $project));
    }

    public function test_a_deactivated_account_loses_every_permission(): void
    {
        $administrator = $this->userWithRole(DefaultRole::SuperAdministrator);
        $administrator->forceFill(['is_active' => false])->save();

        $this->assertFalse($administrator->can('projects.view'));
    }

    public function test_an_unknown_permission_is_denied(): void
    {
        $this->assertFalse($this->userWithRole(DefaultRole::SuperAdministrator)->can('payroll.unknown'));
    }

    public function test_visible_projects_are_limited_to_memberships_without_a_company_role(): void
    {
        [$own] = Project::factory()->count(3)->create();
        $access = $this->app->make(AccessControl::class);

        $member = $this->memberOf($own, DefaultRole::SiteSupervisor);

        $this->assertSame([$own->id], $access->visibleProjects($member)->pluck('id')->all());
        $this->assertCount(3, $access->visibleProjects($this->userWithRole(DefaultRole::FinanceOfficer))->get());
        $this->assertCount(0, $access->visibleProjects(User::factory()->create())->get());
    }

    /**
     * The starting matrix in docs/04-alur-dan-hak-akses.md.
     *
     * @param  list<string>  $allowed
     * @param  list<string>  $denied
     */
    #[DataProvider('defaultMatrix')]
    public function test_default_roles_follow_the_documented_matrix(DefaultRole $role, array $allowed, array $denied): void
    {
        $user = $this->userWithRole($role);

        foreach ($allowed as $permission) {
            $this->assertTrue($user->can($permission), "{$role->value} harus memiliki {$permission}");
        }

        foreach ($denied as $permission) {
            $this->assertFalse($user->can($permission), "{$role->value} tidak boleh memiliki {$permission}");
        }
    }

    /**
     * @return iterable<string, array{DefaultRole, list<string>, list<string>}>
     */
    public static function defaultMatrix(): iterable
    {
        yield 'super administrator' => [DefaultRole::SuperAdministrator, ['users.manage', 'modules.manage', 'workforce.payroll.approve', 'logistics.export'], []];
        yield 'company administrator' => [DefaultRole::CompanyAdministrator, ['users.manage', 'projects.manage', 'procurement.orders.manage'], ['procurement.orders.approve', 'workforce.payroll.approve', 'inventory.manage']];
        yield 'project manager' => [DefaultRole::ProjectManager, ['procurement.requests.approve', 'workforce.overtime.approve', 'projects.manage'], ['users.view', 'procurement.orders.manage', 'modules.manage']];
        yield 'site supervisor' => [DefaultRole::SiteSupervisor, ['procurement.requests.manage', 'workforce.attendance.manage'], ['procurement.orders.view', 'workforce.payroll.manage', 'projects.manage']];
        yield 'procurement officer' => [DefaultRole::ProcurementOfficer, ['procurement.orders.manage', 'procurement.orders.export'], ['procurement.orders.approve', 'workforce.attendance.view']];
        yield 'warehouse officer' => [DefaultRole::WarehouseOfficer, ['inventory.manage', 'procurement.orders.view'], ['inventory.approve', 'workforce.attendance.view']];
        yield 'workforce administrator' => [DefaultRole::WorkforceAdministrator, ['workforce.payroll.manage'], ['workforce.payroll.approve', 'inventory.view']];
        yield 'finance officer' => [DefaultRole::FinanceOfficer, ['workforce.payroll.approve', 'procurement.orders.approve', 'logistics.approve'], ['workforce.payroll.manage', 'procurement.requests.approve']];
        yield 'equipment officer' => [DefaultRole::EquipmentOfficer, ['equipment.manage'], ['equipment.approve', 'workforce.attendance.view']];
        yield 'logistics officer' => [DefaultRole::LogisticsOfficer, ['logistics.manage'], ['logistics.approve', 'procurement.orders.view']];
    }
}
