<?php

namespace Tests\Feature\Core\Access;

use App\Core\Access\Actions\CreateUser;
use App\Core\Access\Actions\IssueTemporaryPassword;
use App\Core\Access\Actions\SetUserActivation;
use App\Core\Access\Actions\UpdateUser;
use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    public function test_a_new_account_receives_a_temporary_password_that_must_be_changed(): void
    {
        $created = $this->app->make(CreateUser::class)->handle(
            $this->userWithRole(DefaultRole::CompanyAdministrator),
            ['name' => 'Siti Aminah', 'email' => 'Siti@Contoh.id', 'phone' => null],
            [Role::fromDefault(DefaultRole::FinanceOfficer)->id],
        );

        $this->assertSame('siti@contoh.id', $created->user->email);
        $this->assertTrue($created->user->must_change_password);
        $this->assertTrue(Hash::check($created->temporaryPassword, $created->user->password));
        $this->assertTrue($created->user->can('workforce.payroll.approve'));
    }

    public function test_a_company_administrator_cannot_grant_the_super_administrator_role(): void
    {
        $this->expectException(BusinessRuleViolation::class);

        $this->app->make(CreateUser::class)->handle(
            $this->userWithRole(DefaultRole::CompanyAdministrator),
            ['name' => 'Penyusup', 'email' => 'x@contoh.id', 'phone' => null],
            [Role::fromDefault(DefaultRole::SuperAdministrator)->id],
        );
    }

    public function test_a_company_administrator_cannot_touch_a_super_administrator_account(): void
    {
        $administrator = $this->userWithRole(DefaultRole::CompanyAdministrator);
        $target = $this->userWithRole(DefaultRole::SuperAdministrator)->fresh();

        $attempts = [
            fn () => $this->app->make(UpdateUser::class)->handle($administrator, $target, ['name' => 'A', 'email' => 'ambil@contoh.id', 'phone' => null], []),
            fn () => $this->app->make(SetUserActivation::class)->handle($administrator, $target, false),
            fn () => $this->app->make(IssueTemporaryPassword::class)->handle($administrator, $target),
        ];

        foreach ($attempts as $attempt) {
            $this->assertRuleViolation($attempt);
        }

        $this->assertSame($target->getAttributes(), $target->fresh()->getAttributes());
    }

    public function test_nobody_changes_their_own_roles_or_deactivates_themselves(): void
    {
        $administrator = $this->userWithRole(DefaultRole::SuperAdministrator);

        $this->assertRuleViolation(fn () => $this->app->make(SetUserActivation::class)->handle($administrator, $administrator, false));
        $this->assertRuleViolation(fn () => $this->app->make(UpdateUser::class)->handle(
            $administrator, $administrator, ['name' => 'A', 'email' => $administrator->email, 'phone' => null], [],
        ));

        $this->assertTrue($administrator->fresh()->isSuperAdministrator());
    }

    public function test_a_deactivated_account_can_be_activated_again_with_its_roles(): void
    {
        $administrator = $this->userWithRole(DefaultRole::SuperAdministrator);
        $user = $this->userWithRole(DefaultRole::FinanceOfficer);
        $activation = $this->app->make(SetUserActivation::class);

        $activation->handle($administrator, $user, false);
        $this->assertFalse($user->fresh()->can('projects.view'));

        $activation->handle($administrator, $user, true);
        $this->assertTrue($user->fresh()->can('projects.view'));
    }

    public function test_the_first_administrator_is_created_from_the_command_line(): void
    {
        $this->artisan('connexis:create-admin')
            ->expectsQuestion('Nama lengkap', 'Rama Pratama')
            ->expectsQuestion('Email', 'rama@contoh.id')
            ->expectsQuestion('Kata sandi', 'rahasia12345')
            ->assertSuccessful();

        $user = User::firstWhere('email', 'rama@contoh.id');
        $this->assertTrue($user->isSuperAdministrator());
        $this->assertFalse($user->must_change_password);
    }

    public function test_without_a_terminal_the_first_administrator_gets_a_temporary_password(): void
    {
        $this->artisan('connexis:create-admin', ['--nama' => 'Rama Pratama', '--email' => 'Rama@contoh.id'])
            ->expectsOutputToContain('Kata sandi sementara')
            ->assertSuccessful();

        $user = User::firstWhere('email', 'rama@contoh.id');
        $this->assertTrue($user->isSuperAdministrator());
        $this->assertTrue($user->must_change_password);
    }

    private function assertRuleViolation(callable $attempt): void
    {
        try {
            $attempt();
        } catch (BusinessRuleViolation) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Tindakan ini seharusnya ditolak.');
    }
}
