<?php

namespace Database\Factories;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectMember>
 */
class ProjectMemberFactory extends Factory
{
    protected $model = ProjectMember::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'user_id' => User::factory(),
            'role_id' => fn () => Role::fromDefault(DefaultRole::SiteSupervisor)->id,
        ];
    }

    public function withRole(DefaultRole $role): static
    {
        return $this->state(fn () => ['role_id' => Role::fromDefault($role)->id]);
    }
}
