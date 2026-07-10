<?php

namespace Modules\UserManagement\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\UserManagement\Models\WorkspaceMember;
use Modules\UserManagement\Repositories\WorkspaceMemberRepository;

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

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(WorkspaceMemberRepository $workspaceMemberRepository): array
    {
        return [
            function (Validator $validator) use ($workspaceMemberRepository): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                try {
                    $member = $workspaceMemberRepository->findByUser((int) $this->route('user'));
                } catch (ModelNotFoundException) {
                    return;
                }

                $actingRole = $workspaceMemberRepository->roleFor((int) $this->workspaceId(), $this->user()->id);
                $requestedRole = $this->input('role');
                $actingIsSuperadmin = $actingRole === WorkspaceMember::ROLE_SUPERADMIN;

                if (! $actingIsSuperadmin && $requestedRole === WorkspaceMember::ROLE_SUPERADMIN) {
                    $validator->errors()->add('role', 'Only a superadmin can grant the superadmin role.');
                }

                if (! $actingIsSuperadmin && $member->isSuperadmin()) {
                    $validator->errors()->add('user', 'Only a superadmin can change the role of a superadmin.');
                }

                if ($member->isSuperadmin()
                    && $requestedRole !== WorkspaceMember::ROLE_SUPERADMIN
                    && $workspaceMemberRepository->superadminCount($member->workspace_id) <= 1) {
                    $validator->errors()->add('user', 'The last workspace superadmin cannot be demoted.');
                }
            },
        ];
    }
}
