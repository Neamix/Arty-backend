<?php

namespace Modules\ProjectManagment\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\ProjectManagment\Models\Comment;
use Modules\ProjectManagment\Models\Lead;

/**
 * @extends Factory<Comment>
 */
class CommentFactory extends Factory
{
    protected $model = Comment::class;

    public function definition(): array
    {
        return [
            'workspace_id' => fn (array $attributes) => Lead::withoutGlobalScopes()->findOrFail($attributes['lead_id'])->workspace_id,
            'project_id' => fn (array $attributes) => Lead::withoutGlobalScopes()->findOrFail($attributes['lead_id'])->project_id,
            'lead_id' => Lead::factory(),
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
