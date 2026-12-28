<?php

namespace Tests;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectMember;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    use LazilyRefreshDatabase;

    /**
     * Roles, permissions, and modules exist in every environment, so tests start with them too.
     *
     * @var class-string
     */
    protected $seeder = AccessSeeder::class;

    protected function userWithRole(DefaultRole $role): User
    {
        return User::factory()->withRole($role)->create();
    }

    protected function memberOf(Project $project, DefaultRole $role): User
    {
        $user = User::factory()->create();

        ProjectMember::factory()
            ->for($project)
            ->for($user)
            ->create(['role_id' => Role::fromDefault($role)->id]);

        return $user;
    }

    /**
     * Reads only what the page shows. Its scripts and attributes hold random tokens, which now and then
     * contain "Rp" too.
     */
    protected function assertShowsNoAmount(TestResponse $page): void
    {
        $this->assertStringNotContainsString('Rp', strip_tags((string) preg_replace('/<script\b.*?<\/script>/s', '', (string) $page->getContent())));
    }
}
