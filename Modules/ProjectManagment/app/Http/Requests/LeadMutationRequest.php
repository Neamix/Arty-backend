<?php

namespace Modules\ProjectManagment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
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

                if ($this->requiresTitleField()) {
                    $titleField = $form?->fields->firstWhere('is_title', true);

                    if ($titleField === null || blank($titleField->default_value)) {
                        $validator->errors()->add('form', 'The project form must have a title field with a default value before saving a lead.');
                    }
                }

                if (! is_array($this->input('answers')) || $form === null) {
                    return;
                }

                $fields = $form->fields->keyBy('id');

                foreach ($this->input('answers', []) as $index => $answer) {
                    $field = $fields->get($answer['field_id'] ?? null);

                    if ($field === null) {
                        $validator->errors()->add('answers', 'Each answer must reference a field that belongs to the project form.');
                        $validator->errors()->add("answers.{$index}.field_id", 'This field does not belong to the project form.');

                        continue;
                    }

                    if ($field->type === 'select'
                        && filled($answer['value'] ?? null)
                        && ! $field->options->pluck('value')->containsStrict($answer['value'])) {
                        $validator->errors()->add("answers.{$index}.value", 'The selected value is invalid for this field.');
                    }
                }
            },
        ];
    }

    abstract protected function requiresTitleField(): bool;
}
