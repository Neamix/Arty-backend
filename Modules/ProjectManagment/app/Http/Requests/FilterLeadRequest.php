<?php

namespace Modules\ProjectManagment\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Models\Project;

class FilterLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'due_from' => ['nullable', 'date'],
            'due_to' => ['nullable', 'date', 'after_or_equal:due_from'],
            'answers' => ['nullable', 'array'],
            'answers.*.field_id' => ['required', 'integer'],
            'answers.*.value' => ['required', 'string'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! is_array($this->input('answers'))) {
                    return;
                }

                /** @var Project $project */
                $project = $this->route('project');
                $fields = Form::where('project_id', $project->id)
                    ->with('fields.options')
                    ->first()?->fields
                    ->keyBy('id') ?? collect();

                foreach ($this->input('answers', []) as $index => $answer) {
                    $field = $fields->get($answer['field_id'] ?? null);

                    if ($field === null) {
                        $validator->errors()->add("answers.{$index}.field_id", 'This field does not belong to the project form.');

                        continue;
                    }

                    if ($field->type === 'select'
                        && ! $field->options->pluck('value')->containsStrict($answer['value'] ?? null)) {
                        $validator->errors()->add("answers.{$index}.value", 'The selected value is invalid for this field.');
                    }
                }
            },
        ];
    }
}
