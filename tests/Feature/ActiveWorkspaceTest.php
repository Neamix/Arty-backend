<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\ClientRepository;
use Modules\ProjectManagment\Models\Project;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

function userInTwoWorkspaces(): array
{
    $user = User::factory()->create();

    $first = Workspace::factory()->create(['owner_id' => $user->id]);
    $second = Workspace::factory()->create(['owner_id' => $user->id]);

    WorkspaceMember::insert([
        ['workspace_id' => $first->id, 'user_id' => $user->id, 'role' => WorkspaceMember::ROLE_SUPERADMIN],
        ['workspace_id' => $second->id, 'user_id' => $user->id, 'role' => WorkspaceMember::ROLE_SUPERADMIN],
    ]);

    test()->actingAs($user, 'api');

    return [$user, $first, $second];
}

it('scopes reads to the workspace named in the X-Workspace-Slug header', function () {
    [$user, $first, $second] = userInTwoWorkspaces();

    grantProjectRole(Project::create(['workspace_id' => $first->id, 'title' => 'First WS']), $user);
    grantProjectRole(Project::create(['workspace_id' => $second->id, 'title' => 'Second WS A']), $user);
    grantProjectRole(Project::create(['workspace_id' => $second->id, 'title' => 'Second WS B']), $user);

    $this->withHeader('X-Workspace-Slug', $second->slug)
        ->getJson('/api/v1/projects')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('assigns new records to the workspace named in the X-Workspace-Slug header', function () {
    [, , $second] = userInTwoWorkspaces();

    $this->withHeader('X-Workspace-Slug', $second->slug)
        ->postJson('/api/v1/projects', [
            'title' => 'Created In Second',
            'fields' => [[
                'label' => 'Name',
                'type' => 'text',
                'is_title' => true,
                'default_value' => 'Untitled',
            ]],
        ])->assertCreated();

    $this->assertDatabaseHas('projects', [
        'workspace_id' => $second->id,
        'title' => 'Created In Second',
    ]);
});

it('rejects a scoped request that omits the workspace header', function () {
    userInTwoWorkspaces();

    $this->getJson('/api/v1/projects')->assertForbidden();
});

it('rejects an empty workspace header', function () {
    userInTwoWorkspaces();

    $this->withHeader('X-Workspace-Slug', '')
        ->getJson('/api/v1/projects')
        ->assertForbidden();
});

it('rejects an unknown workspace slug', function () {
    userInTwoWorkspaces();

    $this->withHeader('X-Workspace-Slug', 'does-not-exist')
        ->getJson('/api/v1/projects')
        ->assertForbidden();
});

it('rejects a slug for a workspace the user does not belong to', function () {
    userInTwoWorkspaces();

    $foreign = Workspace::factory()->create();

    $this->withHeader('X-Workspace-Slug', $foreign->slug)
        ->getJson('/api/v1/projects')
        ->assertForbidden();
});

it('does not change a record workspace_id on update', function () {
    [$user, , $second] = userInTwoWorkspaces();

    $project = Project::create(['workspace_id' => $second->id, 'title' => 'Original']);
    grantProjectRole($project, $user);

    $this->withHeader('X-Workspace-Slug', $second->slug)
        ->putJson("/api/v1/projects/{$project->id}", ['title' => 'Renamed'])
        ->assertOk();

    $this->assertDatabaseHas('projects', [
        'id' => $project->id,
        'workspace_id' => $second->id,
        'title' => 'Renamed',
    ]);
});

it('stamps the active workspace on create even when another workspace_id is supplied', function () {
    [$user, $first, $second] = userInTwoWorkspaces();

    // Resolve the active workspace context the way a real request would.
    $this->withHeader('X-Workspace-Slug', $second->slug)->getJson('/api/v1/projects')->assertOk();

    $project = Project::create(['workspace_id' => $first->id, 'title' => 'Escalation Attempt']);

    expect($project->workspace_id)->toBe($second->id);
});

it('allows registration without a workspace header', function () {
    app(ClientRepository::class)->createPersonalAccessGrantClient('Test Personal Access Client', 'users');

    $this->postJson('/api/v1/auth/register', [
        'name' => 'New User',
        'email' => 'new-user@example.com',
        'password' => 'Password1',
        'password_confirmation' => 'Password1',
    ])->assertCreated();
});

it('allows login without a workspace header', function () {
    app(ClientRepository::class)->createPersonalAccessGrantClient('Test Personal Access Client', 'users');

    $user = User::factory()->create(['password' => bcrypt('Password1')]);

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'Password1',
    ])->assertOk();
});
