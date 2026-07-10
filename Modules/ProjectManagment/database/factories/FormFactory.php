<?php

namespace Modules\ProjectManagment\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Models\Project;

/**
 * @extends Factory<Form>
 */
class FormFactory extends Factory
{
    protected $model = Form::class;

    public function definition(): array
    {
        return [
            'workspace_id' => fn (array $attributes) => Project::withoutGlobalScopes()->findOrFail($attributes['project_id'])->workspace_id,
            'project_id' => Project::factory(),
            'name' => fake()->words(2, true),
        ];
    }
}
