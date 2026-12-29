<?php

namespace Tests\Feature\Core\Access;

use App\Core\Access\DefaultRole;
use App\Core\Access\Livewire\RoleForm;
use App\Core\Access\Livewire\UserForm;
use App\Core\Access\Livewire\UserIndex;
use App\Core\Access\Models\Role;
use App\Core\ModuleRegistry\Livewire\CompanyModules;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessPagesTest extends TestCase
{
    #[DataProvider('pages')]
    public function test_company_pages_open_only_for_roles_with_permission(string $address, DefaultRole $allowed, DefaultRole $denied): void
    {
        $this->actingAs($this->userWithRole($allowed))->get($address)->assertOk();
        $this->actingAs($this->userWithRole($denied))->get($address)->assertForbidden();
    }

    /**
     * @return iterable<string, array{string, DefaultRole, DefaultRole}>
     */
    public static function pages(): iterable
    {
        yield 'clients' => ['/pemberi-kerja', DefaultRole::ProjectManager, DefaultRole::WarehouseOfficer];
        yield 'users' => ['/pengguna', DefaultRole::CompanyAdministrator, DefaultRole::ProjectManager];
        yield 'new user' => ['/pengguna/baru', DefaultRole::CompanyAdministrator, DefaultRole::FinanceOfficer];
        yield 'roles' => ['/peran', DefaultRole::CompanyAdministrator, DefaultRole::ProjectManager];
        yield 'new role' => ['/peran/baru', DefaultRole::SuperAdministrator, DefaultRole::CompanyAdministrator];
        yield 'modules' => ['/pengaturan/modul', DefaultRole::CompanyAdministrator, DefaultRole::ProjectManager];
        yield 'new project' => ['/proyek/baru', DefaultRole::ProjectManager, DefaultRole::FinanceOfficer];
    }

    public function test_a_project_role_does_not_open_company_pages(): void
    {
        $manager = $this->memberOf(Project::factory()->create(), DefaultRole::ProjectManager);

        $this->actingAs($manager)->get('/pemberi-kerja')->assertForbidden();
        $this->actingAs($manager)->get('/proyek/baru')->assertForbidden();
    }

    public function test_an_account_is_created_and_its_password_leaves_no_trace_in_the_page(): void
    {
        $page = Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(UserForm::class)
            ->set(['name' => 'Siti Aminah', 'email' => 'siti@contoh.id', 'role_ids' => [(string) Role::fromDefault(DefaultRole::FinanceOfficer)->id]])
            ->call('save')
            ->assertHasNoErrors();

        $password = null;
        $page->assertDispatched('temporary-password', function (string $event, array $params) use (&$password): bool {
            $password = $params['password'];

            return true;
        });

        $this->assertStringNotContainsString($password, json_encode($page->snapshot, JSON_THROW_ON_ERROR));
        $this->assertTrue(User::firstWhere('email', 'siti@contoh.id')->must_change_password);
    }

    public function test_an_email_address_belongs_to_one_account(): void
    {
        User::factory()->create(['email' => 'siti@contoh.id']);

        Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(UserForm::class)
            ->set(['name' => 'Siti', 'email' => 'SITI@contoh.id'])
            ->call('save')
            ->assertHasErrors(['email' => 'unique']);
    }

    public function test_a_company_administrator_sees_why_a_super_administrator_cannot_be_changed(): void
    {
        $target = $this->userWithRole(DefaultRole::SuperAdministrator);

        Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(UserForm::class, ['user' => $target])
            ->call('setActive', false)
            ->assertDispatched('toast', type: 'error');

        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_the_user_list_can_be_searched(): void
    {
        User::factory()->create(['name' => 'Bagus Setiawan']);
        User::factory()->inactive()->create(['name' => 'Dewi Lestari']);

        Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(UserIndex::class)
            ->set('search', 'bagus')->call('filter')->assertSee('Bagus Setiawan')->assertDontSee('Dewi Lestari')
            ->set(['search' => '', 'status' => 'nonaktif'])->call('filter')->assertSee('Dewi Lestari')->assertDontSee('Bagus Setiawan');
    }

    public function test_a_company_administrator_reads_roles_but_cannot_save_them(): void
    {
        $role = Role::fromDefault(DefaultRole::WarehouseOfficer);

        Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(RoleForm::class, ['role' => $role])
            ->assertDontSee('Simpan perubahan')
            ->set('permissions', ['users.manage'])
            ->call('save')
            ->assertForbidden();

        $this->assertFalse($role->fresh()->hasPermissionTo('users.manage'));
    }

    public function test_a_super_administrator_changes_a_role_from_the_page(): void
    {
        $role = Role::fromDefault(DefaultRole::WarehouseOfficer);

        Livewire::actingAs($this->userWithRole(DefaultRole::SuperAdministrator))->test(RoleForm::class, ['role' => $role])
            ->set('permissions', ['logistics.manage'])
            ->call('save')
            ->assertRedirect('/peran');

        $this->assertEqualsCanonicalizing(['logistics.view', 'logistics.manage'], $role->fresh()->permissions->pluck('name')->all());
    }

    public function test_a_module_is_switched_off_for_the_company(): void
    {
        Livewire::actingAs($this->userWithRole(DefaultRole::CompanyAdministrator))->test(CompanyModules::class)
            ->call('toggle', 'logistics', false);

        $this->assertFalse($this->app->make(ModuleActivation::class)->isEnabledForCompany('logistics'));
    }

    public function test_the_account_page_opens_for_everyone(): void
    {
        $this->actingAs(User::factory()->create())->get('/akun')->assertOk()->assertSee('Ganti kata sandi');
    }
}
