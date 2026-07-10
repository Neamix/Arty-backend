<?php

namespace Modules\ProjectManagment\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\ProjectManagment\Models\Lead;
use Modules\ProjectManagment\Models\Project;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    protected $model = Lead::class;

    public function definition(): array
    {
        return [
            'workspace_id' => fn (array $attributes) => Project::withoutGlobalScopes()->findOrFail($attributes['project_id'])->workspace_id,
            'project_id' => Project::factory(),
            'due_date' => fake()->optional()->dateTimeBetween('now', '+1 month'),
        ];
    }
}
