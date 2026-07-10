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

function createAnswerFixture(?string $titleDefault = 'Untitled'): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id]);
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ]);
    test()->actingAs($user, 'api')->withHeader('X-Workspace-Slug', $workspace->slug);

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Typed Answers']);
    grantProjectRole($project, $user);
    $form = Form::create(['workspace_id' => $workspace->id, 'project_id' => $project->id]);
    $title = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => 'Name',
        'type' => 'text',
        'sort_order' => 1,
        'default_value' => $titleDefault,
        'is_title' => true,
    ]);

    return [$workspace, $project, $form, $title];
}

function addField(Workspace $workspace, Form $form, string $type, array $attributes = []): Field
{
    return Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => ucfirst($type).' Field',
        'type' => $type,
        'sort_order' => 10,
        ...$attributes,
    ]);
}

it('validates select answers against active option ids', function () {
    [$workspace, $project, $form] = createAnswerFixture();
    $select = addField($workspace, $form, 'select');
    $active = FieldOption::create([
        'workspace_id' => $workspace->id, 'field_id' => $select->id,
        'label' => 'Open', 'value' => 'open', 'sort_order' => 1,
    ]);
    $inactive = FieldOption::create([
        'workspace_id' => $workspace->id, 'field_id' => $select->id,
        'label' => 'Closed', 'value' => 'closed', 'sort_order' => 2, 'is_active' => false,
    ]);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $select->id, 'value' => 999999]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['answers.0.value']);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $select->id, 'value' => $inactive->id]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['answers.0.value']);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $select->id, 'value' => $active->id]],
    ])->assertCreated();
});

it('validates checkbox answers as arrays of active option ids', function () {
    [$workspace, $project, $form] = createAnswerFixture();
    $checkbox = addField($workspace, $form, 'checkbox');
    $one = FieldOption::create([
        'workspace_id' => $workspace->id, 'field_id' => $checkbox->id,
        'label' => 'One', 'value' => 'one', 'sort_order' => 1,
    ]);
    $two = FieldOption::create([
        'workspace_id' => $workspace->id, 'field_id' => $checkbox->id,
        'label' => 'Two', 'value' => 'two', 'sort_order' => 2,
    ]);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $checkbox->id, 'value' => $one->id]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['answers.0.value']);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $checkbox->id, 'value' => [$one->id, 999999]]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['answers.0.value']);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $checkbox->id, 'value' => [$one->id, $two->id]]],
    ])->assertCreated();
});

it('validates map answers as lat lng objects', function () {
    [$workspace, $project, $form] = createAnswerFixture();
    $map = addField($workspace, $form, 'map');

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $map->id, 'value' => 'Alexandria']],
    ])->assertUnprocessable()->assertJsonValidationErrors(['answers.0.value']);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $map->id, 'value' => ['lat' => 31.2001]]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['answers.0.value']);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $map->id, 'value' => [
            'lat' => 31.2001, 'lng' => 29.9187, 'address' => 'Alexandria, Egypt',
        ]]],
    ])->assertCreated();
});

it('validates date answers as Y-m-d', function () {
    [$workspace, $project, $form] = createAnswerFixture();
    $date = addField($workspace, $form, 'date');

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $date->id, 'value' => '10/07/2026']],
    ])->assertUnprocessable()->assertJsonValidationErrors(['answers.0.value']);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $date->id, 'value' => '2026-07-10']],
    ])->assertCreated();
});

it('validates datetime answers as ISO 8601 with timezone', function () {
    [$workspace, $project, $form] = createAnswerFixture();
    $datetime = addField($workspace, $form, 'datetime');

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $datetime->id, 'value' => '2026-07-10 15:30:00']],
    ])->assertUnprocessable()->assertJsonValidationErrors(['answers.0.value']);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $datetime->id, 'value' => '2026-07-10T15:30:00+03:00']],
    ])->assertCreated();
});

it('enforces required fields on lead creation', function () {
    [$workspace, $project, $form] = createAnswerFixture();
    $required = addField($workspace, $form, 'text', ['is_required' => true]);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [],
    ])->assertUnprocessable()->assertJsonValidationErrors(['answers']);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $required->id, 'value' => 'present']],
    ])->assertCreated();
});

it('accepts a lead whose title comes from the submitted answer when the default is blank', function () {
    [, $project, , $title] = createAnswerFixture(null);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $title->id, 'value' => 'Explicit Title']],
    ])->assertCreated()->assertJsonPath('data.title', 'Explicit Title');
});

it('rejects a lead whose effective title is empty', function () {
    [, $project, , $title] = createAnswerFixture(null);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $title->id, 'value' => null]],
    ])->assertUnprocessable();

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [],
    ])->assertUnprocessable();
});
