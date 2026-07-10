<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\FieldOption;
use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Models\Project;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

function actingFormUserWithWorkspace(): array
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

it('creates a form when a project is created', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();

    $this->postJson('/api/v1/projects', [
        'title' => 'With Form',
        'fields' => [[
            'label' => 'Name',
            'type' => 'text',
            'is_title' => true,
            'default_value' => 'Untitled',
        ]],
    ])->assertCreated();

    $project = Project::where('title', 'With Form')->firstOrFail();

    $this->assertDatabaseHas('forms', ['project_id' => $project->id]);
});

it('updates an existing form through the upsert endpoint', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Pipeline']);
    grantProjectRole($project, $user);
    Form::create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'name' => 'Old']);

    $this->putJson("/api/v1/projects/{$project->id}/form", ['name' => 'New'])
        ->assertOk()
        ->assertJsonPath('data.name', 'New');

    $this->assertDatabaseHas('forms', ['project_id' => $project->id, 'name' => 'New']);
    $this->assertDatabaseCount('forms', 1);
});

it('resolves a form by project id and refreshes its cache', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();

    $unrelatedProject = Project::create(['workspace_id' => $workspace->id, 'title' => 'Unrelated']);
    Form::create(['workspace_id' => $workspace->id, 'project_id' => $unrelatedProject->id, 'name' => 'Other']);
    Project::create(['workspace_id' => $workspace->id, 'title' => 'Formless Spacer']);
    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Target']);
    grantProjectRole($project, $user);
    $form = Form::create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'name' => 'Target Form']);

    expect($form->id)->not->toBe($project->id);

    $this->getJson("/api/v1/projects/{$project->id}/form")
        ->assertOk()
        ->assertJsonPath('data.id', $form->id)
        ->assertJsonPath('data.name', 'Target Form');

    $this->putJson("/api/v1/projects/{$project->id}/form", ['name' => 'Cached Name'])
        ->assertOk();

    expect(Cache::get("workspace:{$workspace->id}:project:{$project->id}:form")['name'])->toBe('Cached Name');
});

it('reports a data-integrity failure instead of creating a missing form', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Formless']);
    grantProjectRole($project, $user);

    $this->getJson("/api/v1/projects/{$project->id}/form")->assertStatus(500);
    $this->putJson("/api/v1/projects/{$project->id}/form", ['name' => 'Fresh'])->assertStatus(500);

    $this->assertDatabaseMissing('forms', ['project_id' => $project->id]);
});

it('rejects upserting a form on a project from another workspace', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();

    $otherWorkspace = Workspace::factory()->create();
    $foreign = Project::create(['workspace_id' => $otherWorkspace->id, 'title' => 'Foreign']);

    $this->putJson("/api/v1/projects/{$foreign->id}/form", ['name' => 'Nope'])
        ->assertNotFound();

    $this->assertDatabaseMissing('forms', ['project_id' => $foreign->id]);
});

it('refreshes the form cache after field and option mutations', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();
    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Cached Form']);
    grantProjectRole($project, $user);
    $form = Form::create(['workspace_id' => $workspace->id, 'project_id' => $project->id]);
    $field = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => 'Status',
        'type' => 'select',
    ]);
    $option = FieldOption::create([
        'workspace_id' => $workspace->id,
        'field_id' => $field->id,
        'label' => 'New',
        'value' => 'new',
    ]);

    $this->getJson("/api/v1/projects/{$project->id}/form")->assertOk();
    $this->patchJson("/api/v1/projects/{$project->id}/fields/{$field->id}", [
        'label' => 'Pipeline Status',
    ])->assertOk();
    $this->patchJson("/api/v1/projects/{$project->id}/fields/{$field->id}/options/{$option->id}", [
        'label' => 'Open',
    ])->assertOk();

    $cached = Cache::get("workspace:{$workspace->id}:project:{$project->id}:form");
    expect($cached['fields'][0]['label'])->toBe('Pipeline Status')
        ->and($cached['fields'][0]['options'][0]['label'])->toBe('Open');
});

it('rejects an option nested through a field from another project', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();
    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'First']);
    grantProjectRole($project, $user);
    Form::create(['workspace_id' => $workspace->id, 'project_id' => $project->id]);
    $otherProject = Project::create(['workspace_id' => $workspace->id, 'title' => 'Other']);
    $otherForm = Form::create(['workspace_id' => $workspace->id, 'project_id' => $otherProject->id]);
    $foreignField = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $otherForm->id,
        'label' => 'Status',
        'type' => 'select',
    ]);

    $this->postJson("/api/v1/projects/{$project->id}/fields/{$foreignField->id}/options", [
        'label' => 'Nope',
        'value' => 'nope',
    ])->assertNotFound();
});

it('keeps exactly one cached title field when title ownership changes', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();
    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Titles']);
    grantProjectRole($project, $user);
    $form = Form::create(['workspace_id' => $workspace->id, 'project_id' => $project->id]);
    Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => 'Old Title',
        'type' => 'text',
        'default_value' => 'Old',
        'is_title' => true,
    ]);
    $newTitle = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => 'New Title',
        'type' => 'text',
    ]);

    $this->patchJson("/api/v1/projects/{$project->id}/fields/{$newTitle->id}", [
        'is_title' => true,
        'default_value' => 'New',
    ])->assertOk();

    expect(Field::where('form_id', $form->id)->where('is_title', true)->count())->toBe(1)
        ->and(collect(Cache::get("workspace:{$workspace->id}:project:{$project->id}:form")['fields'])->where('is_title', true)->count())->toBe(1);
});

it('validates title and last-choice-option deletion in requests', function () {
    [$user, $workspace] = actingFormUserWithWorkspace();
    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Validation']);
    grantProjectRole($project, $user);
    $form = Form::create(['workspace_id' => $workspace->id, 'project_id' => $project->id]);
    $title = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => 'Title',
        'type' => 'text',
        'default_value' => 'Untitled',
        'is_title' => true,
    ]);
    $select = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => 'Status',
        'type' => 'select',
    ]);
    $option = FieldOption::create([
        'workspace_id' => $workspace->id,
        'field_id' => $select->id,
        'label' => 'Open',
        'value' => 'open',
    ]);

    $this->patchJson("/api/v1/projects/{$project->id}/fields/{$title->id}", [
        'is_title' => false,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['is_title']);

    $this->deleteJson("/api/v1/projects/{$project->id}/fields/{$title->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['field']);

    $this->deleteJson("/api/v1/projects/{$project->id}/fields/{$select->id}/options/{$option->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['option']);
});
