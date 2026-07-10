<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Modules\UserManagement\Events\WorkspaceInvitationCreated;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceInvitation;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

function actingWorkspaceSuperadmin(): array
{
    app(ClientRepository::class)->createPersonalAccessGrantClient('Test Personal Access Client', 'users');

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id]);

    test()->actingAs($user, 'api')->withHeader('X-Workspace-Slug', $workspace->slug);

    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ]);

    return [$user, $workspace];
}

function addWorkspaceMember(Workspace $workspace, string $role = WorkspaceMember::ROLE_MEMBER): User
{
    $member = User::factory()->create();

    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $member->id,
        'role' => $role,
    ]);

    return $member;
}

it('invites a new member with the admin role', function () {
    [$owner, $workspace] = actingWorkspaceSuperadmin();
    Event::fake([WorkspaceInvitationCreated::class]);

    $response = $this->postJson('/api/v1/members/invite', [
        'email' => 'invitee@example.com',
        'role' => WorkspaceMember::ROLE_ADMIN,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.email', 'invitee@example.com')
        ->assertJsonPath('data.role', WorkspaceMember::ROLE_ADMIN);

    $this->assertDatabaseHas('workspace_invitations', [
        'workspace_id' => $workspace->id,
        'email' => 'invitee@example.com',
        'role' => WorkspaceMember::ROLE_ADMIN,
        'invited_by' => $owner->id,
        'accepted_at' => null,
    ]);

    Event::assertDispatched(WorkspaceInvitationCreated::class);
});

it('registers a new user through an invitation token', function () {
    [, $workspace] = actingWorkspaceSuperadmin();
    Event::fake([WorkspaceInvitationCreated::class]);

    $this->postJson('/api/v1/members/invite', [
        'email' => 'new-user@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])->assertCreated();

    $plainToken = null;

    Event::assertDispatched(WorkspaceInvitationCreated::class, function (WorkspaceInvitationCreated $event) use (&$plainToken) {
        $query = parse_url($event->invitationUrl, PHP_URL_QUERY);
        parse_str((string) $query, $parameters);
        $plainToken = $parameters['token'] ?? null;

        return is_string($plainToken);
    });

    $response = $this->postJson('/api/v1/members/invitations/register', [
        'token' => $plainToken,
        'name' => 'New User',
        'password' => 'Password1',
        'password_confirmation' => 'Password1',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.email', 'new-user@example.com');

    $createdUser = User::where('email', 'new-user@example.com')->firstOrFail();

    $this->assertDatabaseHas('workspace_members', [
        'workspace_id' => $workspace->id,
        'user_id' => $createdUser->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
    ]);

    $this->assertDatabaseMissing('workspace_invitations', [
        'workspace_id' => $workspace->id,
        'email' => 'new-user@example.com',
        'accepted_at' => null,
    ]);
});

it('prevents removing the last workspace superadmin', function () {
    [$owner] = actingWorkspaceSuperadmin();

    $this->deleteJson("/api/v1/members/{$owner->id}")
        ->assertUnprocessable();
});

it('forbids members from inviting', function () {
    [, $workspace] = actingWorkspaceSuperadmin();

    $member = addWorkspaceMember($workspace);
    test()->actingAs($member, 'api');

    $this->postJson('/api/v1/members/invite', [
        'email' => 'someone@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])->assertForbidden();
});

it('rejects inviting an email that belongs to an existing user', function () {
    [$owner] = actingWorkspaceSuperadmin();

    $this->postJson('/api/v1/members/invite', [
        'email' => $owner->email,
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('rejects inviting an email that already has a pending invitation', function () {
    actingWorkspaceSuperadmin();
    Event::fake([WorkspaceInvitationCreated::class]);

    $this->postJson('/api/v1/members/invite', [
        'email' => 'pending@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])->assertCreated();

    $this->postJson('/api/v1/members/invite', [
        'email' => 'pending@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('rejects inviting with the superadmin role', function () {
    actingWorkspaceSuperadmin();

    $this->postJson('/api/v1/members/invite', [
        'email' => 'someone@example.com',
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');
});

it('rejects an expired invitation token', function () {
    [$owner, $workspace] = actingWorkspaceSuperadmin();

    $plainToken = Str::random(64);

    WorkspaceInvitation::create([
        'workspace_id' => $workspace->id,
        'email' => 'expired@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
        'invited_by' => $owner->id,
        'token' => hash('sha256', $plainToken),
        'expires_at' => now()->subDay(),
    ]);

    $this->getJson("/api/v1/members/invitations/{$plainToken}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('token');
});

it('rejects an already accepted invitation token', function () {
    [$owner, $workspace] = actingWorkspaceSuperadmin();

    $plainToken = Str::random(64);

    $invitation = WorkspaceInvitation::create([
        'workspace_id' => $workspace->id,
        'email' => 'accepted@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
        'invited_by' => $owner->id,
        'token' => hash('sha256', $plainToken),
        'expires_at' => now()->addDay(),
    ]);
    $invitation->forceFill(['accepted_at' => now()])->save();

    $this->postJson('/api/v1/members/invitations/register', [
        'token' => $plainToken,
        'name' => 'Late User',
        'password' => 'Password1',
        'password_confirmation' => 'Password1',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('token');
});
