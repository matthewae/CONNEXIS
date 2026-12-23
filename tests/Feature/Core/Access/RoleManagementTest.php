<?php

namespace Tests\Feature\Core\Access;

use App\Core\Access\Actions\DeleteRole;
use App\Core\Access\Actions\SaveRole;
use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    public function test_a_super_administrator_creates_a_role_with_chosen_permissions(): void
    {
        $role = $this->save(null, 'Estimator', ['projects.view', 'procurement.requests.view']);

        $this->assertSame('estimator', $role->name);
        $this->assertEqualsCanonicalizing(['projects.view', 'procurement.requests.view'], $role->permissions->pluck('name')->all());
    }

    public function test_two_roles_with_the_same_label_receive_different_names(): void
    {
        $this->save(null, 'Estimator', []);
        $second = $this->save(null, 'Estimator', []);

        $this->assertNotSame('estimator', $second->name);
    }

    public function test_changed_permissions_take_effect_immediately(): void
    {
        $user = $this->userWithRole(DefaultRole::WarehouseOfficer);
        $this->assertFalse($user->can('logistics.manage'));

        $this->save(Role::fromDefault(DefaultRole::WarehouseOfficer), 'Petugas Gudang', ['logistics.manage']);

        $this->assertTrue($user->fresh()->can('logistics.manage'));
        $this->assertFalse($user->fresh()->can('inventory.manage'));
    }

    public function test_a_role_that_manages_an_area_can_always_view_it(): void
    {
        $role = $this->save(null, 'Estimator', ['logistics.manage']);

        $this->assertEqualsCanonicalizing(['logistics.view', 'logistics.manage'], $role->permissions->pluck('name')->all());
    }

    public function test_permission_names_that_are_not_registered_are_ignored(): void
    {
        $this->assertSame([], $this->save(null, 'Estimator', ['made.up'])->permissions->all());
    }

    public function test_the_super_administrator_role_cannot_be_changed(): void
    {
        $this->expectException(BusinessRuleViolation::class);

        $this->save(Role::fromDefault(DefaultRole::SuperAdministrator), 'Super Administrator', []);
    }

    public function test_only_a_super_administrator_may_change_roles(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->app->make(SaveRole::class)->handle($this->userWithRole(DefaultRole::CompanyAdministrator), null, ['label' => 'Baru'], []);
    }

    public function test_a_default_role_cannot_be_deleted(): void
    {
        $this->expectException(BusinessRuleViolation::class);

        $this->removeRole(Role::fromDefault(DefaultRole::LogisticsOfficer));
    }

    public function test_a_role_in_use_cannot_be_deleted(): void
    {
        $role = $this->save(null, 'Estimator', ['projects.view']);
        $project = Project::factory()->create();
        $project->members()->create(['user_id' => $this->userWithRole(DefaultRole::SiteSupervisor)->id, 'role_id' => $role->id]);

        $this->expectException(BusinessRuleViolation::class);

        $this->removeRole($role);
    }

    public function test_an_unused_custom_role_can_be_deleted(): void
    {
        $role = $this->save(null, 'Estimator', ['projects.view']);

        $this->removeRole($role);

        $this->assertModelMissing($role);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function save(?Role $role, string $label, array $permissions): Role
    {
        return $this->app->make(SaveRole::class)
            ->handle($this->userWithRole(DefaultRole::SuperAdministrator), $role, ['label' => $label], $permissions);
    }

    private function removeRole(Role $role): void
    {
        $this->app->make(DeleteRole::class)->handle($this->userWithRole(DefaultRole::SuperAdministrator), $role);
    }
}
