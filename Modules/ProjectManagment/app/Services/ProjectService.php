<?php

namespace Modules\ProjectManagment\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Models\ProjectMember;
use Modules\ProjectManagment\Repositories\FormRepository;
use Modules\ProjectManagment\Repositories\ProjectRepository;

class ProjectService
{
    public function __construct(
        private ProjectRepository $projectRepository,
        private FormRepository $formRepository,
        private FieldService $fieldService,
        private FormCacheService $formCache,
    ) {}

    public function filter(array $filters): Collection
    {
        return $this->projectRepository->filterForUser($filters, Auth::id());
    }

    public function find(int $id): Project
    {
        return $this->projectRepository->find($id);
    }

    public function create(array $data): Project
    {
        $project = DB::transaction(function () use ($data) {
            $fields = Arr::pull($data, 'fields', []);

            $project = $this->projectRepository->create([...$data, 'created_by' => Auth::id()]);

            $project->members()->create([
                'user_id' => Auth::id(),
                'role' => ProjectMember::ROLE_ADMIN,
            ]);

            $form = $this->formRepository->create(['project_id' => $project->id]);
            $this->fieldService->createMany($form, $fields);

            return $project;
        });

        $this->formCache->refresh($project->workspace_id, $project->id);

        return $project;
    }

    public function update(int $id, array $data): Project
    {
        $project = $this->projectRepository->find($id);

        return $this->projectRepository->update($project, $data);
    }

    public function delete(int $id): void
    {
        $project = $this->projectRepository->find($id);

        $this->projectRepository->delete($project);
    }
}
