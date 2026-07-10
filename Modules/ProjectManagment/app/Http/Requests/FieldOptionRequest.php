<?php

namespace Modules\ProjectManagment\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\FieldOption;

class FieldOptionRequest extends FormRequest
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
        return [];
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->isMethod('DELETE')) {
                    return;
                }

                /** @var Field $field */
                $field = $this->route('field');
                /** @var FieldOption $option */
                $option = $this->route('option');

                if (in_array($field->type, ['select', 'checkbox'], true) && $field->options()->count() <= 1) {
                    $validator->errors()->add('option', 'A choice field must keep at least one option.');
                }

                if ($field->type === 'select' && $field->default_value === $option->value) {
                    $validator->errors()->add('option', 'The default select option cannot be deleted.');
                }
            },
        ];
    }
}
