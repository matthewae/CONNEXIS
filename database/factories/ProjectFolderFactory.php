<?php

namespace Database\Factories;

use App\Core\Projects\Models\ProjectFolder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectFolder>
 */
class ProjectFolderFactory extends Factory
{
    protected $model = ProjectFolder::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Revitalisasi '.fake()->unique()->company(),
        ];
    }
}
