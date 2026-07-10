<?php

namespace Modules\ProjectManagment\Http\Requests;

use DateTimeImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Models\Project;

abstract class LeadMutationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Project $project */
                $project = $this->route('project');
                $form = Form::where('project_id', $project->id)
                    ->with('fields.options')
                    ->first();

                if ($form === null) {
                    $validator->errors()->add('form', 'The project form is missing.');

                    return;
                }

                $answersInput = $this->input('answers');

                // A due_date-only update leaves stored answers untouched.
                if (! $this->requiresTitleField() && ! is_array($answersInput)) {
                    return;
                }

                $fields = $form->fields->keyBy('id');
                $submitted = [];

                foreach (is_array($answersInput) ? $answersInput : [] as $index => $answer) {
                    $field = $fields->get($answer['field_id'] ?? null);

                    if ($field === null) {
                        $validator->errors()->add('answers', 'Each answer must reference a field that belongs to the project form.');
                        $validator->errors()->add("answers.{$index}.field_id", 'This field does not belong to the project form.');

                        continue;
                    }

                    $value = $answer['value'] ?? null;
                    $submitted[$field->id] = $value;

                    if ($value !== null && ($error = $this->valueError($field, $value)) !== null) {
                        $validator->errors()->add("answers.{$index}.value", $error);
                    }
                }

                foreach ($form->fields as $field) {
                    if ($field->is_required && ! $field->is_title && blank($submitted[$field->id] ?? null)) {
                        $validator->errors()->add('answers', "The '{$field->label}' field is required.");
                    }
                }

                $titleField = $form->fields->firstWhere('is_title', true);

                if ($titleField === null) {
                    $validator->errors()->add('form', 'The project form must have a title field.');

                    return;
                }

                if (blank($submitted[$titleField->id] ?? null) && blank($titleField->default_value)) {
                    $validator->errors()->add('answers', 'The lead needs a non-empty title answer or a title field default value.');
                }
            },
        ];
    }

    abstract protected function requiresTitleField(): bool;

    private function valueError(Field $field, mixed $value): ?string
    {
        return match ($field->type) {
            'text' => is_string($value) ? null : 'The answer must be a string.',
            'select' => $this->optionError($field, [$value]),
            'checkbox' => is_array($value)
                ? $this->optionError($field, $value)
                : 'The answer must be an array of option ids.',
            'map' => $this->mapError($value),
            'date' => $this->dateError($value),
            'datetime' => $this->datetimeError($value),
            default => null,
        };
    }

    /**
     * @param  array<int, mixed>  $ids
     */
    private function optionError(Field $field, array $ids): ?string
    {
        $activeIds = $field->options->where('is_active', true)->pluck('id')->all();

        foreach ($ids as $id) {
            if (! is_int($id) || ! in_array($id, $activeIds, true)) {
                return 'The answer must reference active options of this field.';
            }
        }

        return null;
    }

    private function mapError(mixed $value): ?string
    {
        if (! is_array($value) || ! is_numeric($value['lat'] ?? null) || ! is_numeric($value['lng'] ?? null)) {
            return 'The answer must be an object with numeric lat and lng.';
        }

        return null;
    }

    private function dateError(mixed $value): ?string
    {
        if (is_string($value)) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

            if ($parsed !== false && $parsed->format('Y-m-d') === $value) {
                return null;
            }
        }

        return 'The answer must use the YYYY-MM-DD format.';
    }

    private function datetimeError(mixed $value): ?string
    {
        if (is_string($value)
            && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/', $value) === 1
            && strtotime($value) !== false) {
            return null;
        }

        return 'The answer must be an ISO 8601 datetime with timezone information.';
    }
}
