<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\ProjectManagment\Models\Project;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

function actingUserWithWorkspace(): array
{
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

function validProjectTitleField(): array
{
    return [
        'label' => 'Name',
        'type' => 'text',
        'is_title' => true,
        'default_value' => 'Untitled',
    ];
}

it('lists only projects within the user workspaces', function () {
    [$user, $workspace] = actingUserWithWorkspace();

    grantProjectRole(Project::create(['workspace_id' => $workspace->id, 'title' => 'Mine A']), $user);
    grantProjectRole(Project::create(['workspace_id' => $workspace->id, 'title' => 'Mine B']), $user);

    $otherWorkspace = Workspace::factory()->create();
    Project::create(['workspace_id' => $otherWorkspace->id, 'title' => 'Theirs']);

    $response = $this->getJson('/api/v1/projects');

    $response->assertOk()->assertJsonCount(2, 'data');
});

it('filters projects by title', function () {
    [$user, $workspace] = actingUserWithWorkspace();

    grantProjectRole(Project::create(['workspace_id' => $workspace->id, 'title' => 'Apollo']), $user);
    grantProjectRole(Project::create(['workspace_id' => $workspace->id, 'title' => 'Gemini']), $user);

    $response = $this->getJson('/api/v1/projects?title=Apol');

    $response->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Apollo');
});

it('stores the description and creator on project creation', function () {
    [$user, $workspace] = actingUserWithWorkspace();

    $this->postJson('/api/v1/projects', [
        'title' => 'Described',
        'description' => 'A project with context.',
        'fields' => [validProjectTitleField()],
    ])->assertCreated()
        ->assertJsonPath('data.description', 'A project with context.');

    $this->assertDatabaseHas('projects', [
        'title' => 'Described',
        'description' => 'A project with context.',
        'created_by' => $user->id,
    ]);
});

it('creates a project assigned to the user workspace', function () {
    [$user, $workspace] = actingUserWithWorkspace();

    $response = $this->postJson('/api/v1/projects', [
        'title' => 'New Project',
        'fields' => [validProjectTitleField()],
    ]);

    $response->assertCreated()->assertJsonPath('data.title', 'New Project');

    $this->assertDatabaseHas('projects', [
        'workspace_id' => $workspace->id,
        'title' => 'New Project',
    ]);

    $project = Project::where('title', 'New Project')->firstOrFail();
    expect(Cache::get("workspace:{$workspace->id}:project:{$project->id}:form")['fields'][0]['label'])->toBe('Name');
});

it('requires exactly one title field with a default value', function (array $fields) {
    actingUserWithWorkspace();

    $this->postJson('/api/v1/projects', [
        'title' => 'Invalid Title Fields',
        'fields' => $fields,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['fields']);
})->with([
    'no title' => [[['label' => 'Name', 'type' => 'text']]],
    'two titles' => [[
        validProjectTitleField(),
        [...validProjectTitleField(), 'label' => 'Second'],
    ]],
    'blank default' => [[
        [...validProjectTitleField(), 'default_value' => ''],
    ]],
]);

it('rejects creating a project without form fields', function () {
    actingUserWithWorkspace();

    $this->postJson('/api/v1/projects', ['title' => 'No Fields'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['fields']);
});

it('creates option records for choice fields on project creation', function () {
    [$user, $workspace] = actingUserWithWorkspace();

    $this->postJson('/api/v1/projects', [
        'title' => 'With Choices',
        'fields' => [
            validProjectTitleField(),
            [
                'label' => 'Interests',
                'type' => 'checkbox',
                'options' => [
                    ['label' => 'Sports', 'value' => 'sports'],
                    ['label' => 'Music', 'value' => 'music'],
                ],
            ],
        ],
    ])->assertCreated();

    $this->assertDatabaseHas('fields', ['label' => 'Interests', 'type' => 'checkbox']);
    $this->assertDatabaseHas('field_options', ['label' => 'Sports', 'value' => 'sports']);
    $this->assertDatabaseHas('field_options', ['label' => 'Music', 'value' => 'music']);
});

it('rejects a choice field without options on project creation', function () {
    actingUserWithWorkspace();

    $this->postJson('/api/v1/projects', [
        'title' => 'Broken Choices',
        'fields' => [
            validProjectTitleField(),
            ['label' => 'Interests', 'type' => 'checkbox'],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['fields.1.options']);
});

it('rejects invalid select defaults and duplicate option values', function (array $selectField, string $error) {
    actingUserWithWorkspace();

    $this->postJson('/api/v1/projects', [
        'title' => 'Invalid Select',
        'fields' => [validProjectTitleField(), $selectField],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors([$error]);
})->with([
    'invalid default' => [[
        'label' => 'Status',
        'type' => 'select',
        'default_value' => 'closed',
        'options' => [['label' => 'Open', 'value' => 'open']],
    ], 'fields.1.default_value'],
    'duplicate values' => [[
        'label' => 'Status',
        'type' => 'select',
        'options' => [
            ['label' => 'Open', 'value' => 'open'],
            ['label' => 'Also Open', 'value' => 'open'],
        ],
    ], 'fields.1.options'],
]);

it('ignores a client supplied workspace_id and uses the user workspace', function () {
    [$user, $workspace] = actingUserWithWorkspace();

    $otherWorkspace = Workspace::factory()->create();

    $this->postJson('/api/v1/projects', [
        'title' => 'Forced',
        'workspace_id' => $otherWorkspace->id,
        'fields' => [validProjectTitleField()],
    ])->assertCreated();

    $this->assertDatabaseHas('projects', [
        'workspace_id' => $workspace->id,
        'title' => 'Forced',
    ]);

    $this->assertDatabaseMissing('projects', [
        'workspace_id' => $otherWorkspace->id,
        'title' => 'Forced',
    ]);
});

it('keeps a project in the user workspace on update', function () {
    [$user, $workspace] = actingUserWithWorkspace();

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Stay']);
    grantProjectRole($project, $user);

    $this->putJson("/api/v1/projects/{$project->id}", ['title' => 'Renamed'])
        ->assertOk();

    $this->assertDatabaseHas('projects', [
        'id' => $project->id,
        'workspace_id' => $workspace->id,
        'title' => 'Renamed',
    ]);
});

it('shows an owned project', function () {
    [$user, $workspace] = actingUserWithWorkspace();

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Visible']);
    grantProjectRole($project, $user);

    $this->getJson("/api/v1/projects/{$project->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $project->id);
});

it('hides a project from another workspace', function () {
    [$user, $workspace] = actingUserWithWorkspace();

    $otherWorkspace = Workspace::factory()->create();
    $foreign = Project::create(['workspace_id' => $otherWorkspace->id, 'title' => 'Hidden']);

    $this->getJson("/api/v1/projects/{$foreign->id}")->assertNotFound();
});

it('updates an owned project', function () {
    [$user, $workspace] = actingUserWithWorkspace();

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Old']);
    grantProjectRole($project, $user);

    $this->putJson("/api/v1/projects/{$project->id}", ['title' => 'Updated'])
        ->assertOk()
        ->assertJsonPath('data.title', 'Updated');

    $this->assertDatabaseHas('projects', ['id' => $project->id, 'title' => 'Updated']);
});

it('deletes an owned project', function () {
    [$user, $workspace] = actingUserWithWorkspace();

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Doomed']);
    grantProjectRole($project, $user);

    $this->deleteJson("/api/v1/projects/{$project->id}")->assertOk();

    $this->assertSoftDeleted('projects', ['id' => $project->id]);
});

it('requires authentication', function () {
    $this->getJson('/api/v1/projects')->assertUnauthorized();
});
