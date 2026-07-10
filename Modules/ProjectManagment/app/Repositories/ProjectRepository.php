<?php

namespace Modules\ProjectManagment\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\ProjectManagment\Models\Project;

class ProjectRepository
{
    public function __construct(private Project $project) {}

    public function filterForUser(array $filters, int $userId): Collection
    {
        return $this->project
            ->filter($filters)
            ->whereHas('members', fn (Builder $members) => $members->where('user_id', $userId))
            ->latest()
            ->get();
    }

    public function find(int $id): Project
    {
        return $this->project->findOrFail($id);
    }

    public function create(array $data): Project
    {
        return $this->project->create($data);
    }

    public function update(Project $project, array $data): Project
    {
        $project->update($data);

        return $project->refresh();
    }

    public function delete(Project $project): void
    {
        $project->delete();
    }
}
