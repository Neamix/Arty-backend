<?php

namespace Modules\ProjectManagment\Repositories;

use Modules\ProjectManagment\Models\Form;

class FormRepository
{
    public function __construct(private Form $form) {}

    public function find(int $id): Form
    {
        return $this->form->findOrFail($id);
    }

    public function findByProjectWithFields(int $projectId): Form
    {
        return $this->form->where('project_id', $projectId)
            ->with('fields.options')
            ->firstOrFail();
    }

    public function create(array $data): Form
    {
        return $this->form->create($data);
    }

    public function firstOrCreateForProject(int $projectId): Form
    {
        return $this->form->firstOrCreate(['project_id' => $projectId]);
    }

    public function updateOrCreateForProject(int $projectId, array $data): Form
    {
        return $this->form->updateOrCreate(['project_id' => $projectId], $data);
    }
}
