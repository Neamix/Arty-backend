<?php

namespace Modules\ProjectManagment\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\ProjectManagment\Models\Field;

class UpdateFieldRequest extends FormRequest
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
            'label' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'required', Rule::in(['text', 'select', 'checkbox', 'map', 'date', 'datetime'])],
            'is_required' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'config' => ['sometimes', 'nullable', 'array'],
            'default_value' => ['sometimes', 'nullable', 'string', 'max:255', 'required_if:is_title,true'],
            'is_title' => ['sometimes', 'boolean'],
            'options' => ['sometimes', 'array'],
            'options.*.label' => ['required_with:options', 'string', 'max:255'],
            'options.*.value' => ['required_with:options', 'string', 'max:255', 'distinct:strict'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Field $field */
                $field = $this->route('field');
                $type = $this->input('type', $field->type);

                if (! in_array($type, ['text', 'select', 'checkbox', 'map', 'date', 'datetime'], true)) {
                    return;
                }

                $options = $this->has('options')
                    ? collect($this->input('options', []))
                    : $field->options()->get(['value'])->map->only('value');

                if (in_array($type, ['select', 'checkbox'], true) && $options->isEmpty()) {
                    $validator->errors()->add('options', 'Choice fields require at least one option.');
                }

                if (! in_array($type, ['select', 'checkbox'], true) && $this->has('options') && $options->isNotEmpty()) {
                    $validator->errors()->add('options', 'Only select and checkbox fields may have options.');
                }

                if ($field->is_title && $this->has('is_title') && ! $this->boolean('is_title')) {
                    $validator->errors()->add('is_title', 'Assign another title field before unsetting the current title field.');
                }

                $isTitle = $this->has('is_title') ? $this->boolean('is_title') : $field->is_title;
                $defaultValue = $this->has('default_value') ? $this->input('default_value') : $field->default_value;

                if ($isTitle && blank($defaultValue)) {
                    $validator->errors()->add('default_value', 'The title field must have a non-empty default value.');
                }

                if ($type === 'select' && filled($defaultValue) && ! $options->pluck('value')->containsStrict($defaultValue)) {
                    $validator->errors()->add('default_value', 'The default value must match one of the select options.');
                }
            },
        ];
    }
}
