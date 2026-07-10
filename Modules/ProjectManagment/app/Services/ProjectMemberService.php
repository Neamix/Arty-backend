<?php

namespace Modules\ProjectManagment\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Models\ProjectMember;
use Modules\ProjectManagment\Repositories\ProjectMemberRepository;
use Modules\UserManagement\Models\WorkspaceMember;

class ProjectMemberService
{
    public function __construct(
        private ProjectMemberRepository $projectMemberRepository,
    ) {}

    public function filter(Project $project, array $filters): Collection
    {
        return $this->projectMemberRepository->filter([...$filters, 'project_id' => $project->id]);
    }

    public function add(Project $project, array $data): ProjectMember
    {
        $workspaceRole = $this->projectMemberRepository->workspaceRoleFor($project->workspace_id, $data['user_id']);

        if ($workspaceRole === null) {
            throw ValidationException::withMessages([
                'user_id' => 'The user must belong to the workspace before joining a project.',
            ]);
        }

        if ($this->projectMemberRepository->existsForProject($project->id, $data['user_id'])) {
            throw ValidationException::withMessages([
                'user_id' => 'The user is already a member of this project.',
            ]);
        }

        return $this->projectMemberRepository->create([
            'project_id' => $project->id,
            'user_id' => $data['user_id'],
            'role' => $data['role'] ?? $this->inheritedRole($workspaceRole),
        ]);
    }

    public function changeRole(ProjectMember $member, string $role): ProjectMember
    {
        if ($member->isAdmin() && $role !== ProjectMember::ROLE_ADMIN) {
            $this->guardNotLastAdmin($member, 'role');
        }

        return $this->projectMemberRepository->update($member, ['role' => $role]);
    }

    public function remove(ProjectMember $member): void
    {
        if ($member->isAdmin()) {
            $this->guardNotLastAdmin($member, 'projectMember');
        }

        $this->projectMemberRepository->delete($member);
    }

    private function inheritedRole(string $workspaceRole): string
    {
        return in_array($workspaceRole, WorkspaceMember::MANAGER_ROLES, true)
            ? ProjectMember::ROLE_ADMIN
            : ProjectMember::ROLE_MEMBER;
    }

    private function guardNotLastAdmin(ProjectMember $member, string $errorKey): void
    {
        if ($this->projectMemberRepository->adminCount($member->project_id) <= 1) {
            throw ValidationException::withMessages([
                $errorKey => 'A project must keep at least one admin.',
            ]);
        }
    }
}
