<?php

namespace Tests\Feature\Core\Access;

use App\Core\Access\Actions\SynchronizeAccess;
use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SynchronizeAccessTest extends TestCase
{
    public function test_changes_made_by_an_administrator_survive_the_next_update(): void
    {
        $role = Role::fromDefault(DefaultRole::WarehouseOfficer);
        $role->revokePermissionTo('inventory.export');
        $role->givePermissionTo('logistics.manage');
        $role->update(['label' => 'Kepala Gudang']);

        $this->app->make(SynchronizeAccess::class)->handle();

        $role = Role::fromDefault(DefaultRole::WarehouseOfficer)->load('permissions');
        $this->assertFalse($role->hasPermissionTo('inventory.export'));
        $this->assertTrue($role->hasPermissionTo('logistics.manage'));
        $this->assertSame('Kepala Gudang', $role->label);
    }

    public function test_a_new_permission_is_granted_to_its_default_roles(): void
    {
        Permission::findByName('inventory.export')->delete();

        $this->app->make(SynchronizeAccess::class)->handle();

        $this->assertTrue(Role::fromDefault(DefaultRole::WarehouseOfficer)->hasPermissionTo('inventory.export'));
        $this->assertFalse(Role::fromDefault(DefaultRole::LogisticsOfficer)->hasPermissionTo('inventory.export'));
    }

    public function test_running_it_twice_creates_no_duplicates(): void
    {
        $before = [Role::count(), Permission::count()];

        $this->artisan('connexis:sync')->assertSuccessful();

        $this->assertSame($before, [Role::count(), Permission::count()]);
        $this->assertSame(10, Role::count());
    }
}
