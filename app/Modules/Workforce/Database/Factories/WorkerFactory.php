<?php

namespace App\Modules\Workforce\Database\Factories;

use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Workforce\Models\Position;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\WorkerClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Worker>
 */
class WorkerFactory extends Factory
{
    protected $model = Worker::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->numerify('PK-9###'),
            'name' => fake()->unique()->name(),
            'class' => WorkerClass::External,
            'position_id' => Position::factory(),
            'is_active' => true,
        ];
    }

    public function internal(): static
    {
        return $this->state(['class' => WorkerClass::Internal]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    /**
     * On the crew of a project since long ago.
     */
    public function onCrewOf(Project $project): static
    {
        return $this->afterCreating(fn (Worker $worker) => $worker->crews()->create([
            'project_id' => $project->id,
            'joined_on' => today()->subYear(),
        ]));
    }

    public function earning(string $dailyRate): static
    {
        return $this->afterCreating(fn (Worker $worker) => $worker->rates()->create([
            'daily_rate' => $dailyRate,
            'effective_from' => today()->subYear(),
            'created_by' => User::factory()->create()->id,
        ]));
    }
}
