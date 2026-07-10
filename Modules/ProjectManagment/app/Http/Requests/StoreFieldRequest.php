<?php

namespace Modules\ProjectManagment\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFieldRequest extends FormRequest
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
            'label' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['text', 'select', 'checkbox', 'map', 'date', 'datetime'])],
            'is_required' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'config' => ['nullable', 'array'],
            'default_value' => ['nullable', 'string', 'max:255', 'required_if:is_title,true'],
            'is_title' => ['boolean'],
            'options' => [
                Rule::requiredIf(fn (): bool => in_array($this->input('type'), ['select', 'checkbox'], true)),
                Rule::prohibitedIf(fn (): bool => ! in_array($this->input('type'), ['select', 'checkbox'], true)),
                'array',
                'min:1',
            ],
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
                if ($this->input('type') !== 'select' || blank($this->input('default_value'))) {
                    return;
                }

                if (! collect($this->input('options', []))->pluck('value')->containsStrict($this->input('default_value'))) {
                    $validator->errors()->add('default_value', 'The default value must match one of the select options.');
                }
            },
        ];
    }
}
