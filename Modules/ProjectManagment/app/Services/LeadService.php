<?php

namespace Modules\ProjectManagment\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\Lead;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Repositories\FieldRepository;
use Modules\ProjectManagment\Repositories\FormRepository;
use Modules\ProjectManagment\Repositories\LeadRepository;

class LeadService
{
    public function __construct(
        private FormRepository $formRepository,
        private FieldRepository $fieldRepository,
        private LeadRepository $leadRepository,
        private LeadCacheService $leadCache,
    ) {}

    public function filter(Project $project, array $data): array
    {
        $leads = $this->leadRepository->filter([
            ...Arr::only($data, ['due_from', 'due_to', 'answers']),
            'project_id' => $project->id,
        ]);

        return $this->leadCache->page($leads);
    }

    public function find(Lead $lead): array
    {
        return $this->leadCache->get($lead);
    }

    public function create(Project $project, array $data): array
    {
        $titleField = $this->titleField($project->id);

        $lead = DB::transaction(function () use ($project, $titleField, $data) {
            $lead = $this->leadRepository->create([
                'project_id' => $project->id,
                'due_date' => $data['due_date'] ?? null,
            ]);

            $this->leadRepository->syncAnswers($lead, $this->buildAnswers($titleField, $data['answers'] ?? []));

            return $lead;
        });

        return $this->leadCache->get($lead);
    }

    public function update(Project $project, Lead $lead, array $data): array
    {
        $lead = DB::transaction(function () use ($project, $lead, $data) {
            if (array_key_exists('due_date', $data)) {
                $lead = $this->leadRepository->update($lead, ['due_date' => $data['due_date']]);
            }

            if (array_key_exists('answers', $data)) {
                $this->leadRepository->syncAnswers($lead, $this->buildAnswers(
                    $this->titleField($project->id),
                    $data['answers'] ?? [],
                ));
            }

            return $lead;
        });

        return $this->leadCache->get($lead);
    }

    public function delete(Lead $lead): void
    {
        $this->leadRepository->delete($lead);
    }

    private function titleField(int $projectId): Field
    {
        $form = $this->formRepository->firstOrCreateForProject($projectId);

        return $this->fieldRepository->titleFieldOrFail($form->id);
    }

    /**
     * @param  array<int, array{field_id: int, value: string|null}>  $answers
     * @return array<int, string|null> map of field_id => value, always including the title field
     */
    private function buildAnswers(Field $titleField, array $answers): array
    {
        $map = [];

        foreach ($answers as $answer) {
            $map[$answer['field_id']] = $answer['value'] ?? null;
        }

        if (! array_key_exists($titleField->id, $map)) {
            $map[$titleField->id] = null;
        }

        return $map;
    }
}
