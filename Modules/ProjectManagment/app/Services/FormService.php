<?php

namespace Modules\ProjectManagment\Services;

use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Repositories\FormRepository;
use Modules\ProjectManagment\Repositories\ProjectRepository;

class FormService
{
    public function __construct(
        private ProjectRepository $projectRepository,
        private FormRepository $formRepository,
    ) {}

    public function find(int $projectId): Form
    {
        return $this->formRepository->find($projectId);
    }

    public function findOrCreate(int $projectId): Form
    {
        return $this->formRepository->firstOrCreateForProject($projectId);
    }

    public function upsert(int $projectId, array $data): Form
    {
        $project = $this->projectRepository->find($projectId);

        return $this->formRepository->updateOrCreateForProject($project->id, $data);
    }
}
