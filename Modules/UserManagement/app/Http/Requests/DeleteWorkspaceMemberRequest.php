<?php

namespace Modules\UserManagement\Http\Requests;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\Validator;
use Modules\UserManagement\Models\WorkspaceMember;
use Modules\UserManagement\Repositories\WorkspaceMemberRepository;

class DeleteWorkspaceMemberRequest extends WorkspaceAdminRequest
{
    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(WorkspaceMemberRepository $workspaceMemberRepository): array
    {
        return [
            function (Validator $validator) use ($workspaceMemberRepository): void {
                try {
                    $member = $workspaceMemberRepository->findByUser((int) $this->route('user'));
                } catch (ModelNotFoundException) {
                    return;
                }

                if (! $member->isSuperadmin()) {
                    return;
                }

                $actingRole = $workspaceMemberRepository->roleFor((int) $this->workspaceId(), $this->user()->id);

                if ($actingRole !== WorkspaceMember::ROLE_SUPERADMIN) {
                    $validator->errors()->add('user', 'Only a superadmin can remove a superadmin.');
                }

                if ($workspaceMemberRepository->superadminCount($member->workspace_id) <= 1) {
                    $validator->errors()->add('user', 'The last workspace superadmin cannot be removed.');
                }
            },
        ];
    }
}
