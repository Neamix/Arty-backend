<?php

namespace Modules\UserManagement\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\UserManagement\Models\WorkspaceMember;

class WorkspaceMemberRepository
{
    public function __construct(private WorkspaceMember $workspaceMember) {}

    public function filter(array $filters): Collection
    {
        return $this->workspaceMember
            ->with('user')
            ->filter($filters)
            ->latest()
            ->get();
    }

    public function find(int $id): WorkspaceMember
    {
        return $this->workspaceMember->findOrFail($id);
    }

    public function findByUser(int $userId): WorkspaceMember
    {
        return $this->workspaceMember->filter(['user_id' => $userId])->firstOrFail();
    }

    public function create(array $attributes): WorkspaceMember
    {
        return $this->workspaceMember->create($attributes);
    }

    public function update(WorkspaceMember $workspaceMember, array $data): WorkspaceMember
    {
        $workspaceMember->update($data);

        return $workspaceMember->refresh()->load('user');
    }

    public function delete(WorkspaceMember $workspaceMember): void
    {
        $workspaceMember->delete();
    }

    public function existsForUser(int $workspaceId, int $userId): bool
    {
        return $this->workspaceMember
            ->withoutGlobalScopes()
            ->filter([
                'workspace_id' => $workspaceId,
                'user_id' => $userId,
            ])
            ->exists();
    }

    public function superadminCount(int $workspaceId): int
    {
        return $this->workspaceMember
            ->withoutGlobalScopes()
            ->filter([
                'workspace_id' => $workspaceId,
                'role' => WorkspaceMember::ROLE_SUPERADMIN,
            ])
            ->count();
    }

    public function roleFor(int $workspaceId, int $userId): ?string
    {
        return $this->workspaceMember
            ->withoutGlobalScopes()
            ->filter([
                'workspace_id' => $workspaceId,
                'user_id' => $userId,
            ])
            ->value('role');
    }
}
