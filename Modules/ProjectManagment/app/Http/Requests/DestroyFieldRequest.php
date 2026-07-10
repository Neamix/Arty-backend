<?php

namespace Modules\ProjectManagment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\ProjectManagment\Models\Field;

class DestroyFieldRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [];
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

                if ($field->is_title) {
                    $validator->errors()->add('field', 'Assign another title field before deleting the current title field.');
                }
            },
        ];
    }
}
