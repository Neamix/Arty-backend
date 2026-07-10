<?php

namespace Modules\ProjectManagment\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\FieldOption;

/**
 * @extends Factory<FieldOption>
 */
class FieldOptionFactory extends Factory
{
    protected $model = FieldOption::class;

    public function definition(): array
    {
        $label = fake()->unique()->word();

        return [
            'workspace_id' => fn (array $attributes) => Field::withoutGlobalScopes()->findOrFail($attributes['field_id'])->workspace_id,
            'field_id' => Field::factory()->select(),
            'label' => $label,
            'value' => Str::slug($label),
            'sort_order' => fake()->numberBetween(1, 20),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
