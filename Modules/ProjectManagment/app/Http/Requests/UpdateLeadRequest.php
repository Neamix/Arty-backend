<?php

namespace Modules\ProjectManagment\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

class UpdateLeadRequest extends LeadMutationRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'due_date' => ['nullable', 'date'],
            'answers' => ['nullable', 'array'],
            'answers.*.field_id' => ['required_with:answers', 'integer', 'distinct'],
            'answers.*.value' => ['nullable', 'string'],
        ];
    }

    protected function requiresTitleField(): bool
    {
        return $this->has('answers');
    }
}
