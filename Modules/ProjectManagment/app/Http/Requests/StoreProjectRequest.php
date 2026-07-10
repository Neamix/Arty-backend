<?php

namespace Modules\ProjectManagment\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProjectRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'avatar_name' => ['nullable', 'string', 'max:255'],
            'fields' => ['required', 'array', 'min:1'],
            'fields.*.label' => ['required', 'string', 'max:255'],
            'fields.*.type' => ['required', Rule::in(['text', 'select', 'checkbox', 'map', 'date', 'datetime'])],
            'fields.*.is_required' => ['boolean'],
            'fields.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'fields.*.config' => ['nullable', 'array'],
            'fields.*.default_value' => ['nullable', 'string', 'max:255', 'required_if:fields.*.is_title,true'],
            'fields.*.is_title' => ['boolean'],
            'fields.*.options' => ['required_if:fields.*.type,select,checkbox', 'array', 'min:1'],
            'fields.*.options.*.label' => ['required_with:fields.*.options', 'string', 'max:255'],
            'fields.*.options.*.value' => ['required_with:fields.*.options', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $titleFields = collect($this->input('fields', []))->where('is_title', true);

                if ($titleFields->count() !== 1) {
                    $validator->errors()->add('fields', 'Exactly one field must be marked as the title field.');
                }

                $titleField = $titleFields->first();

                if ($titleField !== null && blank($titleField['default_value'] ?? null)) {
                    $validator->errors()->add('fields', 'The title field must have a non-empty default value.');
                }

                foreach ($this->input('fields', []) as $index => $field) {
                    if (! in_array($field['type'] ?? null, ['select', 'checkbox'], true) && ! empty($field['options'])) {
                        $validator->errors()->add("fields.{$index}.options", 'Only select and checkbox fields may have options.');
                    }

                    $optionValues = collect($field['options'] ?? [])->pluck('value');

                    if ($optionValues->duplicatesStrict()->isNotEmpty()) {
                        $validator->errors()->add("fields.{$index}.options", 'Option values must be unique within a field.');
                    }

                    if (($field['type'] ?? null) === 'select'
                        && filled($field['default_value'] ?? null)
                        && ! $optionValues->containsStrict($field['default_value'])) {
                        $validator->errors()->add("fields.{$index}.default_value", 'The default value must match one of the select options.');
                    }
                }
            },
        ];
    }
}
