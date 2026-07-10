<?php

namespace Modules\ProjectManagment\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\ProjectManagment\Models\Project;
use Modules\UserManagement\Models\Workspace;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'title' => fake()->catchPhrase(),
            'description' => fake()->optional()->sentence(),
        ];
    }
}
