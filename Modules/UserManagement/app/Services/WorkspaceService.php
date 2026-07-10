<?php

namespace Modules\UserManagement\Services;

use App\Models\User;
use Illuminate\Support\Str;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;
use Modules\UserManagement\Repositories\WorkspaceMemberRepository;
use Modules\UserManagement\Repositories\WorkspaceRepository;

class WorkspaceService
{
    public function __construct(
        private WorkspaceRepository $workspaceRepository,
        private WorkspaceMemberRepository $workspaceMemberRepository,
    ) {}

    public function createForOwner(User $owner, ?string $name = null): Workspace
    {
        $name = $name ?: "{$owner->name}'s Workspace";

        $workspace = $this->workspaceRepository->create([
            'owner_id' => $owner->id,
            'name' => $name,
            'slug' => Str::slug($name).'-'.uniqid($owner->id),
        ]);

        $this->workspaceMemberRepository->create([
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'role' => WorkspaceMember::ROLE_SUPERADMIN,
        ]);

        return $workspace;
    }
}
