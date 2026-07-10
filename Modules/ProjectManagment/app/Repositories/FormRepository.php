<?php

namespace Modules\ProjectManagment\Repositories;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\ProjectManagment\Models\Form;
use RuntimeException;

class FormRepository
{
    public function __construct(private Form $form) {}

    public function find(int $id): Form
    {
        return $this->form->findOrFail($id);
    }

    public function findByProjectWithFields(int $projectId): Form
    {
        try {
            return $this->form->where('project_id', $projectId)
                ->with('fields.options')
                ->firstOrFail();
        } catch (ModelNotFoundException) {
            throw self::missingFormFailure($projectId);
        }
    }

    public function findByProject(int $projectId): Form
    {
        try {
            return $this->form->where('project_id', $projectId)->firstOrFail();
        } catch (ModelNotFoundException) {
            throw self::missingFormFailure($projectId);
        }
    }

    public function create(array $data): Form
    {
        return $this->form->create($data);
    }

    public function updateForProject(int $projectId, array $data): Form
    {
        $form = $this->findByProject($projectId);

        $form->update($data);

        return $form->refresh();
    }

    /**
     * Every project must own exactly one form from creation onward; a read
     * must never create one, so absence is a data-integrity failure.
     */
    private static function missingFormFailure(int $projectId): RuntimeException
    {
        return new RuntimeException("Data integrity failure: project {$projectId} has no form.");
    }
}
