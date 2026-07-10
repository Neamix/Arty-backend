<?php

namespace Modules\ProjectManagment\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\FieldOption;

class UpdateFieldOptionRequest extends FieldOptionRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'required', 'string', 'max:255'],
            'value' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('field_options', 'value')
                    ->where('field_id', $this->route('field')->id)
                    ->ignore($this->route('option')->id),
            ],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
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
                /** @var FieldOption $option */
                $option = $this->route('option');

                if ($field->type === 'select'
                    && $field->default_value === $option->value
                    && $this->has('value')
                    && $this->input('value') !== $option->value) {
                    $validator->errors()->add('value', 'Update the field default before changing this option value.');
                }
            },
        ];
    }
}
