<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\FieldOption;
use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Models\Lead;
use Modules\ProjectManagment\Models\Project;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

function createLeadApiFixture(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id]);
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ]);
    test()->actingAs($user, 'api')->withHeader('X-Workspace-Slug', $workspace->slug);

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Leads']);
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
    $email = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => 'Email',
        'type' => 'text',
        'sort_order' => 2,
    ]);

    return [$workspace, $project, $title, $email, $form];
}

it('creates a project-owned lead and caches its values', function () {
    [, $project, $title, $email] = createLeadApiFixture();

    $response = $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'due_date' => '2026-07-11 10:00:00',
        'answers' => [['field_id' => $email->id, 'value' => 'lead@example.com']],
    ])->assertCreated()
        ->assertJsonPath('data.title', 'Untitled')
        ->assertJsonPath('data.project_id', $project->id);

    $leadId = $response->json('data.id');

    expect(Cache::get("workspace:{$project->workspace_id}:lead:{$leadId}:values"))
        ->toBeArray()
        ->and(Lead::findOrFail($leadId)->answers()->where('field_id', $title->id)->value('value'))->toBeNull();
});

it('synchronizes answers and removes omitted non-title answers', function () {
    [, $project, $title, $email] = createLeadApiFixture();
    $leadId = $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [
            ['field_id' => $title->id, 'value' => 'First'],
            ['field_id' => $email->id, 'value' => 'first@example.com'],
        ],
    ])->json('data.id');

    $this->putJson("/api/v1/projects/{$project->id}/leads/{$leadId}", [
        'answers' => [['field_id' => $title->id, 'value' => 'Updated']],
    ])->assertOk()
        ->assertJsonPath('data.title', 'Updated')
        ->assertJsonCount(1, 'data.answers');

    $this->assertDatabaseMissing('lead_answers', ['lead_id' => $leadId, 'field_id' => $email->id]);
    expect(Cache::get("workspace:{$project->workspace_id}:lead:{$leadId}:values")['title'])->toBe('Updated');
});

it('rejects answers for fields outside the project form', function () {
    [$workspace, $project] = createLeadApiFixture();
    $otherProject = Project::create(['workspace_id' => $workspace->id, 'title' => 'Other']);
    $otherForm = Form::create(['workspace_id' => $workspace->id, 'project_id' => $otherProject->id]);
    $otherField = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $otherForm->id,
        'label' => 'Other',
        'type' => 'text',
    ]);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $otherField->id, 'value' => 'Nope']],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['answers']);
});

it('validates select answers against that fields option ids', function () {
    [$workspace, $project, , , $form] = createLeadApiFixture();
    $status = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => 'Status',
        'type' => 'select',
    ]);
    $open = FieldOption::create([
        'workspace_id' => $workspace->id,
        'field_id' => $status->id,
        'label' => 'Open',
        'value' => 'open',
    ]);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $status->id, 'value' => $open->id + 1]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['answers.0.value']);

    $this->postJson("/api/v1/projects/{$project->id}/leads", [
        'answers' => [['field_id' => $status->id, 'value' => $open->id]],
    ])->assertCreated();
});

it('returns 404 when a lead is nested under another project', function () {
    [$workspace, $project] = createLeadApiFixture();
    $otherProject = Project::create(['workspace_id' => $workspace->id, 'title' => 'Other']);
    $lead = Lead::create(['workspace_id' => $workspace->id, 'project_id' => $otherProject->id]);

    $this->getJson("/api/v1/projects/{$project->id}/leads/{$lead->id}")->assertNotFound();
});
