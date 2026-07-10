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

function createSoftDeleteFixture(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id]);
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ]);
    test()->actingAs($user, 'api')->withHeader('X-Workspace-Slug', $workspace->slug);

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Soft Deletes']);
    grantProjectRole($project, $user);
    $form = Form::create(['workspace_id' => $workspace->id, 'project_id' => $project->id]);
    $title = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => 'Name',
        'type' => 'text',
        'sort_order' => 1,
        'default_value' => 'Untitled',
        'is_title' => true,
    ]);
    $extra = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => 'Notes',
        'type' => 'text',
        'sort_order' => 2,
    ]);

    return [$workspace, $project, $form, $title, $extra];
}

it('soft deletes a project and hides it from reads', function () {
    [, $project] = createSoftDeleteFixture();

    $this->deleteJson("/api/v1/projects/{$project->id}")->assertOk();

    $this->assertSoftDeleted('projects', ['id' => $project->id]);
    $this->getJson("/api/v1/projects/{$project->id}")->assertNotFound();
});

it('soft deletes a lead and forgets its cached values', function () {
    [$workspace, $project] = createSoftDeleteFixture();

    $leadId = $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [],
    ])->assertCreated()->json('data.id');

    $key = "workspace:{$workspace->id}:lead:{$leadId}:values";
    expect(Cache::get($key))->toBeArray();

    $this->deleteJson("/api/v1/projects/{$project->id}/leads/{$leadId}")->assertOk();

    $this->assertSoftDeleted('leads', ['id' => $leadId]);
    expect(Cache::get($key))->toBeNull();
    $this->getJson("/api/v1/projects/{$project->id}/leads/{$leadId}")->assertNotFound();
});

it('soft deletes a field and keeps its historical lead answers', function () {
    [, $project, , , $extra] = createSoftDeleteFixture();

    $leadId = $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $extra->id, 'value' => 'keep me']],
    ])->assertCreated()->json('data.id');

    $this->deleteJson("/api/v1/projects/{$project->id}/fields/{$extra->id}")->assertOk();

    $this->assertSoftDeleted('fields', ['id' => $extra->id]);
    $this->assertDatabaseHas('lead_answers', ['lead_id' => $leadId, 'field_id' => $extra->id]);

    $labels = collect($this->getJson("/api/v1/projects/{$project->id}/fields")->assertOk()->json('data'))
        ->pluck('label');
    expect($labels)->not->toContain('Notes');
});

it('deactivates a field option on delete instead of removing it', function () {
    [$workspace, $project, $form] = createSoftDeleteFixture();

    $choice = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => 'Status',
        'type' => 'select',
        'sort_order' => 3,
    ]);
    $open = FieldOption::create([
        'workspace_id' => $workspace->id,
        'field_id' => $choice->id,
        'label' => 'Open',
        'value' => 'open',
        'sort_order' => 1,
    ]);
    $closed = FieldOption::create([
        'workspace_id' => $workspace->id,
        'field_id' => $choice->id,
        'label' => 'Closed',
        'value' => 'closed',
        'sort_order' => 2,
    ]);

    $this->deleteJson("/api/v1/projects/{$project->id}/fields/{$choice->id}/options/{$closed->id}")
        ->assertOk();

    $this->assertDatabaseHas('field_options', ['id' => $closed->id, 'is_active' => 0]);
    $this->assertDatabaseHas('field_options', ['id' => $open->id, 'is_active' => 1]);
});
