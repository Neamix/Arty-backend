<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Models\Project;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

function actingFormUserWithWorkspace(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id]);

    test()->actingAs($user, 'api')->withHeader('X-Workspace-Slug', $workspace->slug);

    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role_id' => null,
        'is_owner' => true,
    ]);

    return [$user, $workspace];
}

it('creates a form when a project is created', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();

    $this->postJson('/api/v1/projects', [
        'title' => 'With Form',
        'fields' => [['label' => 'Name', 'type' => 'text']],
    ])->assertCreated();

    $project = Project::where('title', 'With Form')->firstOrFail();

    $this->assertDatabaseHas('forms', ['project_id' => $project->id]);
});

it('updates an existing form through the upsert endpoint', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Pipeline']);
    Form::create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'name' => 'Old']);

    $this->putJson("/api/v1/projects/{$project->id}/form", ['name' => 'New'])
        ->assertOk()
        ->assertJsonPath('data.name', 'New');

    $this->assertDatabaseHas('forms', ['project_id' => $project->id, 'name' => 'New']);
    $this->assertDatabaseCount('forms', 1);
});

it('creates the form through the upsert endpoint when missing', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Formless']);

    $this->putJson("/api/v1/projects/{$project->id}/form", ['name' => 'Fresh'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Fresh');

    $this->assertDatabaseHas('forms', ['project_id' => $project->id, 'name' => 'Fresh']);
});

it('rejects upserting a form on a project from another workspace', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();

    $otherWorkspace = Workspace::factory()->create();
    $foreign = Project::create(['workspace_id' => $otherWorkspace->id, 'title' => 'Foreign']);

    $this->putJson("/api/v1/projects/{$foreign->id}/form", ['name' => 'Nope'])
        ->assertNotFound();

    $this->assertDatabaseMissing('forms', ['project_id' => $foreign->id]);
});
