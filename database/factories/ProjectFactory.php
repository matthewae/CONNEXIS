<?php

namespace Database\Factories;

use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\ContractContext;
use App\Core\Projects\Models\Client;
use App\Core\Projects\Models\Project;
use App\Core\Projects\ProjectStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->numerify('PRJ-####'),
            'name' => 'Pembangunan '.fake()->unique()->streetName(),
            'client_id' => Client::factory(),
            'contract_context' => ContractContext::Private,
            'contract_number' => null,
            'location' => fake()->city(),
            'starts_on' => today()->subMonth(),
            'ends_on' => today()->addMonths(5),
            'status' => ProjectStatus::Active,
        ];
    }

    /**
     * Use every module, like a project that was created on the screen.
     */
    public function withModules(): static
    {
        return $this->afterCreating(fn (Project $project) => app(ModuleActivation::class)->activateDefaults($project));
    }
}
