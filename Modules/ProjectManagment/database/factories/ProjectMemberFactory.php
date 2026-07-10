<?php

namespace Modules\ProjectManagment\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Models\ProjectMember;

/**
 * @extends Factory<ProjectMember>
 */
class ProjectMemberFactory extends Factory
{
    protected $model = ProjectMember::class;

    public function definition(): array
    {
        return [
            'workspace_id' => fn (array $attributes) => Project::withoutGlobalScopes()->findOrFail($attributes['project_id'])->workspace_id,
            'project_id' => Project::factory(),
            'user_id' => User::factory(),
            'role' => ProjectMember::ROLE_MEMBER,
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => ProjectMember::ROLE_ADMIN]);
    }

    public function guest(): static
    {
        return $this->state(fn () => ['role' => ProjectMember::ROLE_GUEST]);
    }
}
