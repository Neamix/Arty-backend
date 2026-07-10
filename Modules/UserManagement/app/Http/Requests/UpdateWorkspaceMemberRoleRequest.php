<?php

namespace Modules\UserManagement\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Modules\UserManagement\Models\WorkspaceMember;

class UpdateWorkspaceMemberRoleRequest extends WorkspaceAdminRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::in(WorkspaceMember::ROLES)],
        ];
    }
}
