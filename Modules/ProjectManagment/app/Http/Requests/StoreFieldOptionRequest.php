<?php

namespace Modules\ProjectManagment\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\ProjectManagment\Models\Field;

class StoreFieldOptionRequest extends FieldOptionRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:255'],
            'value' => [
                'required',
                'string',
                'max:255',
                Rule::unique('field_options', 'value')->where('field_id', $this->route('field')->id),
            ],
            'sort_order' => ['nullable', 'integer', 'min:0'],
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

                if (! in_array($field->type, ['select', 'checkbox'], true)) {
                    $validator->errors()->add('field', 'Options may only be added to select and checkbox fields.');
                }
            },
        ];
    }
}
