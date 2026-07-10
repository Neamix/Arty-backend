<?php

namespace Modules\ProjectManagment\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\FieldOption;
use Modules\ProjectManagment\Repositories\FieldOptionRepository;

class FieldOptionService
{
    public function __construct(
        private FieldOptionRepository $fieldOptionRepository,
    ) {}

    public function filter(Field $field, array $filters): Collection
    {
        return $this->fieldOptionRepository->filter([...$filters, 'field_id' => $field->id]);
    }

    public function find(FieldOption $option): FieldOption
    {
        return $option;
    }

    public function create(Field $field, array $data): FieldOption
    {
        return $this->fieldOptionRepository->create([
            'field_id' => $field->id,
            'label' => $data['label'],
            'value' => $data['value'],
            'sort_order' => $data['sort_order'] ?? $this->fieldOptionRepository->nextSortOrder($field->id),
        ]);
    }

    public function update(FieldOption $option, array $data): FieldOption
    {
        return $this->fieldOptionRepository->update($option, Arr::only($data, ['label', 'value', 'sort_order']));
    }

    public function delete(FieldOption $option): void
    {
        $this->fieldOptionRepository->deactivate($option);
    }

    public function insertMany(array $rows): void
    {
        $this->fieldOptionRepository->insertMany($rows);
    }

    public function sync(Field $field, array $options): void
    {
        $this->fieldOptionRepository->replaceForField($field, $options);
        $field->touch();
    }
}
