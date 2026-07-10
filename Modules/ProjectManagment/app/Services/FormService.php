<?php

namespace Modules\ProjectManagment\Services;

use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Repositories\FormRepository;

class FormService
{
    public function __construct(private FormRepository $formRepository) {}

    public function find(int $projectId): Form
    {
        return $this->formRepository->findByProjectWithFields($projectId);
    }

    public function updateForProject(int $projectId, array $data): Form
    {
        return $this->formRepository->updateForProject($projectId, $data);
    }
}
