<?php

namespace Modules\ProjectManagment\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\Lead;
use Modules\ProjectManagment\Models\LeadAnswer;

/**
 * @extends Factory<LeadAnswer>
 */
class LeadAnswerFactory extends Factory
{
    protected $model = LeadAnswer::class;

    public function definition(): array
    {
        return [
            'workspace_id' => fn (array $attributes) => Lead::withoutGlobalScopes()->findOrFail($attributes['lead_id'])->workspace_id,
            'lead_id' => Lead::factory(),
            'field_id' => Field::factory(),
            'value' => fake()->word(),
        ];
    }
}
