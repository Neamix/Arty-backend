<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Models\ProjectMember;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

function createMembershipFixture(string $workspaceRole = WorkspaceMember::ROLE_SUPERADMIN): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id]);
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => $workspaceRole,
    ]);
    test()->actingAs($user, 'api')->withHeader('X-Workspace-Slug', $workspace->slug);

    return [$user, $workspace];
}

function projectWithAdmin(Workspace $workspace, User $admin): array
{
    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Membership']);
    $membership = ProjectMember::create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'user_id' => $admin->id,
        'role' => ProjectMember::ROLE_ADMIN,
    ]);

    return [$project, $membership];
}

it('adds the creator as project admin on project creation', function () {
    [$user] = createMembershipFixture();

    $projectId = $this->postJson('/api/v1/projects', [
        'title' => 'Created',
        'fields' => [['label' => 'Name', 'type' => 'text', 'is_title' => true, 'default_value' => 'Untitled']],
    ])->assertCreated()->json('data.id');

    $this->assertDatabaseHas('project_members', [
        'project_id' => $projectId,
        'user_id' => $user->id,
        'role' => 'admin',
    ]);
});

it('lists project members', function () {
    [$user, $workspace] = createMembershipFixture();
    [$project] = projectWithAdmin($workspace, $user);

    $this->getJson("/api/v1/projects/{$project->id}/members")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.user_id', $user->id)
        ->assertJsonPath('data.0.role', 'admin');
});

it('inherits the project role from the workspace role when none is given', function () {
    [$user, $workspace] = createMembershipFixture();
    [$project] = projectWithAdmin($workspace, $user);

    $workspaceAdmin = User::factory()->create();
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $workspaceAdmin->id,
        'role' => WorkspaceMember::ROLE_ADMIN,
    ]);
    $plainMember = User::factory()->create();
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $plainMember->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
    ]);

    $this->postJson("/api/v1/projects/{$project->id}/members", ['user_id' => $workspaceAdmin->id])
        ->assertCreated()
        ->assertJsonPath('data.role', 'admin');

    $this->postJson("/api/v1/projects/{$project->id}/members", ['user_id' => $plainMember->id])
        ->assertCreated()
        ->assertJsonPath('data.role', 'member');
});

it('accepts an explicit role when adding a member', function () {
    [$user, $workspace] = createMembershipFixture();
    [$project] = projectWithAdmin($workspace, $user);

    $guest = User::factory()->create();
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $guest->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
    ]);

    $this->postJson("/api/v1/projects/{$project->id}/members", [
        'user_id' => $guest->id,
        'role' => 'guest',
    ])->assertCreated()->assertJsonPath('data.role', 'guest');
});

it('rejects adding a user who is not in the workspace', function () {
    [$user, $workspace] = createMembershipFixture();
    [$project] = projectWithAdmin($workspace, $user);

    $outsider = User::factory()->create();

    $this->postJson("/api/v1/projects/{$project->id}/members", ['user_id' => $outsider->id])
        ->assertUnprocessable();
});

it('rejects adding the same member twice', function () {
    [$user, $workspace] = createMembershipFixture();
    [$project] = projectWithAdmin($workspace, $user);

    $this->postJson("/api/v1/projects/{$project->id}/members", ['user_id' => $user->id])
        ->assertUnprocessable();
});

it('updates a project member role', function () {
    [$user, $workspace] = createMembershipFixture();
    [$project] = projectWithAdmin($workspace, $user);

    $other = User::factory()->create();
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $other->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
    ]);
    $membership = ProjectMember::create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'user_id' => $other->id,
        'role' => ProjectMember::ROLE_MEMBER,
    ]);

    $this->patchJson("/api/v1/projects/{$project->id}/members/{$membership->id}", ['role' => 'admin'])
        ->assertOk()
        ->assertJsonPath('data.role', 'admin');
});

it('removes a project member', function () {
    [$user, $workspace] = createMembershipFixture();
    [$project] = projectWithAdmin($workspace, $user);

    $other = User::factory()->create();
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $other->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
    ]);
    $membership = ProjectMember::create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'user_id' => $other->id,
        'role' => ProjectMember::ROLE_MEMBER,
    ]);

    $this->deleteJson("/api/v1/projects/{$project->id}/members/{$membership->id}")->assertOk();

    $this->assertDatabaseMissing('project_members', ['id' => $membership->id]);
});

it('refuses to demote or remove the last project admin', function () {
    [$user, $workspace] = createMembershipFixture();
    [$project, $membership] = projectWithAdmin($workspace, $user);

    $this->patchJson("/api/v1/projects/{$project->id}/members/{$membership->id}", ['role' => 'member'])
        ->assertUnprocessable();

    $this->deleteJson("/api/v1/projects/{$project->id}/members/{$membership->id}")
        ->assertUnprocessable();

    $this->assertDatabaseHas('project_members', ['id' => $membership->id, 'role' => 'admin']);
});

it('scopes member routes to the route project', function () {
    [$user, $workspace] = createMembershipFixture();
    [$project] = projectWithAdmin($workspace, $user);
    [, $foreignMembership] = projectWithAdmin($workspace, $user);

    $this->patchJson("/api/v1/projects/{$project->id}/members/{$foreignMembership->id}", ['role' => 'member'])
        ->assertNotFound();
});
