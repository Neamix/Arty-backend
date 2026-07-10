<?php

namespace Modules\ProjectManagment\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Repositories\FieldRepository;

class FieldService
{
    public function __construct(
        private FormService $formService,
        private FieldRepository $fieldRepository,
        private FieldOptionService $fieldOptionService,
    ) {}

    public function filter(int $projectId, array $filters): Collection
    {
        $form = $this->formService->findOrCreate($projectId);

        return $this->fieldRepository->filter([...$filters, 'form_id' => $form->id]);
    }

    public function find(Field $field): Field
    {
        return $field->load('options');
    }

    public function createMany(Form $form, array $fields): void
    {
        $now = now();
        $rows = [];

        foreach (array_values($fields) as $index => $field) {
            $rows[] = [
                'workspace_id' => $form->workspace_id,
                'form_id' => $form->id,
                'label' => $field['label'],
                'type' => $field['type'],
                'is_required' => $field['is_required'] ?? false,
                'sort_order' => $field['sort_order'] ?? $index + 1,
                'config' => isset($field['config']) ? json_encode($field['config']) : null,
                'default_value' => $field['default_value'] ?? null,
                'is_title' => $field['is_title'] ?? false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->fieldRepository->insertMany($rows);

        $optionRows = [];

        foreach ($this->fieldRepository->forForm($form->id)->values() as $index => $field) {
            foreach (array_values($fields[$index]['options'] ?? []) as $optionIndex => $option) {
                $optionRows[] = [
                    'workspace_id' => $form->workspace_id,
                    'field_id' => $field->id,
                    'label' => $option['label'],
                    'value' => $option['value'],
                    'sort_order' => $optionIndex + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($optionRows !== []) {
            $this->fieldOptionService->insertMany($optionRows);
        }
    }

    public function create(int $projectId, array $data): Field
    {
        $form = $this->formService->findOrCreate($projectId);

        return DB::transaction(function () use ($form, $data) {
            $field = $this->fieldRepository->create([
                'form_id' => $form->id,
                'label' => $data['label'],
                'type' => $data['type'],
                'is_required' => $data['is_required'] ?? false,
                'sort_order' => $data['sort_order'] ?? $this->fieldRepository->nextSortOrder($form->id),
                'config' => $data['config'] ?? null,
                'default_value' => $data['default_value'] ?? null,
                'is_title' => $data['is_title'] ?? false,
            ]);

            if ($field->is_title) {
                $this->fieldRepository->clearTitleFlag($form->id, $field->id);
                $field->touch();
            }

            if (! empty($data['options'])) {
                $this->fieldOptionService->sync($field, $data['options']);
            }

            return $field->load('options');
        });
    }

    public function update(Field $field, array $data): Field
    {
        $type = $data['type'] ?? $field->type;

        if (! in_array($type, ['select', 'checkbox'], true)
            && in_array($field->type, ['select', 'checkbox'], true)
            && ! array_key_exists('options', $data)) {
            $data['options'] = [];
        }

        return DB::transaction(function () use ($field, $data) {
            $field = $this->fieldRepository->update($field, Arr::only($data, ['label', 'type', 'is_required', 'sort_order', 'config', 'default_value', 'is_title']));

            if ($field->is_title) {
                $this->fieldRepository->clearTitleFlag($field->form_id, $field->id);
                $field->touch();
            }

            if (array_key_exists('options', $data)) {
                $this->fieldOptionService->sync($field, $data['options'] ?? []);
            }

            return $field->load('options');
        });
    }

    public function delete(Field $field): void
    {
        $this->fieldRepository->delete($field);
    }
}
