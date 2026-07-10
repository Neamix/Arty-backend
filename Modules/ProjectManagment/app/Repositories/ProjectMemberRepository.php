<?php

namespace Modules\ProjectManagment\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\ProjectManagment\Models\ProjectMember;
use Modules\UserManagement\Models\WorkspaceMember;

class ProjectMemberRepository
{
    public function __construct(
        private ProjectMember $projectMember,
        private WorkspaceMember $workspaceMember,
    ) {}

    public function filter(array $filters): Collection
    {
        return $this->projectMember
            ->filter($filters)
            ->with('user')
            ->orderBy('id')
            ->get();
    }

    public function create(array $data): ProjectMember
    {
        return $this->projectMember->create($data)->load('user');
    }

    public function update(ProjectMember $member, array $data): ProjectMember
    {
        $member->update($data);

        return $member->refresh()->load('user');
    }

    public function delete(ProjectMember $member): void
    {
        $member->delete();
    }

    public function existsForProject(int $projectId, int $userId): bool
    {
        return $this->projectMember
            ->where('project_id', $projectId)
            ->where('user_id', $userId)
            ->exists();
    }

    public function adminCount(int $projectId): int
    {
        return $this->projectMember
            ->where('project_id', $projectId)
            ->where('role', ProjectMember::ROLE_ADMIN)
            ->count();
    }

    public function workspaceRoleFor(int $workspaceId, int $userId): ?string
    {
        return $this->workspaceMember
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->value('role');
    }
}
