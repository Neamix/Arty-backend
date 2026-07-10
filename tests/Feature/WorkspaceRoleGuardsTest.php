<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Passport\ClientRepository;
use Modules\UserManagement\Events\WorkspaceInvitationCreated;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

function guardTestWorkspace(): array
{
    app(ClientRepository::class)->createPersonalAccessGrantClient('Test Personal Access Client', 'users');

    $superadmin = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $superadmin->id]);

    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $superadmin->id,
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ]);

    return [$superadmin, $workspace];
}

function guardTestMember(Workspace $workspace, string $role): User
{
    $user = User::factory()->create();

    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => $role,
    ]);

    return $user;
}

function actAsInWorkspace(User $user, Workspace $workspace): void
{
    test()->actingAs($user, 'api')->withHeader('X-Workspace-Slug', $workspace->slug);
}

it('lets an admin invite a member', function () {
    [, $workspace] = guardTestWorkspace();
    $admin = guardTestMember($workspace, WorkspaceMember::ROLE_ADMIN);
    actAsInWorkspace($admin, $workspace);

    Event::fake([WorkspaceInvitationCreated::class]);

    $this->postJson('/api/v1/members/invite', [
        'email' => 'newbie@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])->assertCreated();
});

it('lets a superadmin promote a member to superadmin', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    $member = guardTestMember($workspace, WorkspaceMember::ROLE_MEMBER);
    actAsInWorkspace($superadmin, $workspace);

    $this->patchJson("/api/v1/members/{$member->id}/role", [
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ])->assertOk()
        ->assertJsonPath('data.role', WorkspaceMember::ROLE_SUPERADMIN);
});

it('forbids an admin from granting the superadmin role', function () {
    [, $workspace] = guardTestWorkspace();
    $admin = guardTestMember($workspace, WorkspaceMember::ROLE_ADMIN);
    $member = guardTestMember($workspace, WorkspaceMember::ROLE_MEMBER);
    actAsInWorkspace($admin, $workspace);

    $this->patchJson("/api/v1/members/{$member->id}/role", [
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');
});

it('forbids an admin from changing a superadmin role', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    $admin = guardTestMember($workspace, WorkspaceMember::ROLE_ADMIN);
    actAsInWorkspace($admin, $workspace);

    $this->patchJson("/api/v1/members/{$superadmin->id}/role", [
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user');
});

it('forbids an admin from removing a superadmin', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    guardTestMember($workspace, WorkspaceMember::ROLE_SUPERADMIN);
    $admin = guardTestMember($workspace, WorkspaceMember::ROLE_ADMIN);
    actAsInWorkspace($admin, $workspace);

    $this->deleteJson("/api/v1/members/{$superadmin->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user');
});

it('lets a superadmin remove another superadmin when one remains', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    $other = guardTestMember($workspace, WorkspaceMember::ROLE_SUPERADMIN);
    actAsInWorkspace($superadmin, $workspace);

    $this->deleteJson("/api/v1/members/{$other->id}")->assertOk();
});

it('prevents demoting the last superadmin', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    actAsInWorkspace($superadmin, $workspace);

    $this->patchJson("/api/v1/members/{$superadmin->id}/role", [
        'role' => WorkspaceMember::ROLE_ADMIN,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user');
});

it('forbids a member from changing roles', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    $member = guardTestMember($workspace, WorkspaceMember::ROLE_MEMBER);
    actAsInWorkspace($member, $workspace);

    $this->patchJson("/api/v1/members/{$superadmin->id}/role", [
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])->assertForbidden();
});

it('forbids a member from removing members', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    $member = guardTestMember($workspace, WorkspaceMember::ROLE_MEMBER);
    actAsInWorkspace($member, $workspace);

    $this->deleteJson("/api/v1/members/{$superadmin->id}")->assertForbidden();
});

it('makes the workspace creator a superadmin on registration', function () {
    app(ClientRepository::class)->createPersonalAccessGrantClient('Test Personal Access Client', 'users');

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Creator',
        'email' => 'creator@example.com',
        'password' => 'Password1',
        'password_confirmation' => 'Password1',
    ])->assertCreated();

    $user = User::where('email', 'creator@example.com')->firstOrFail();

    $this->assertDatabaseHas('workspace_members', [
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ]);
});
