<?php

namespace Modules\UserManagement\Http\Requests;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Context;
use Modules\UserManagement\Models\WorkspaceMember;
use Modules\UserManagement\Repositories\WorkspaceMemberRepository;

class WorkspaceAdminRequest extends FormRequest
{
    public function authorize(WorkspaceMemberRepository $workspaceMemberRepository): bool
    {
        $workspaceId = $this->workspaceId();

        if ($workspaceId === null) {
            return false;
        }

        $role = $workspaceMemberRepository->roleFor($workspaceId, $this->user()->id);

        return in_array($role, WorkspaceMember::MANAGER_ROLES, true);
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [];
    }

    protected function workspaceId(): ?int
    {
        return Context::getHidden('active_workspace_id');
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Only workspace admins can perform this action.');
    }
}
