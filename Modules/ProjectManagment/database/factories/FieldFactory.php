<?php

namespace Modules\ProjectManagment\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\Form;

/**
 * @extends Factory<Field>
 */
class FieldFactory extends Factory
{
    protected $model = Field::class;

    public function definition(): array
    {
        return [
            'workspace_id' => fn (array $attributes) => Form::withoutGlobalScopes()->findOrFail($attributes['form_id'])->workspace_id,
            'form_id' => Form::factory(),
            'label' => fake()->word(),
            'type' => 'text',
            'is_required' => false,
            'sort_order' => fake()->numberBetween(1, 20),
            'is_title' => false,
        ];
    }

    public function title(): static
    {
        return $this->state(fn () => [
            'is_title' => true,
            'default_value' => 'Untitled',
        ]);
    }

    public function select(): static
    {
        return $this->state(fn () => ['type' => 'select']);
    }
}
