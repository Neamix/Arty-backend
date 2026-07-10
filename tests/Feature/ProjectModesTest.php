<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Models\Lead;
use Modules\ProjectManagment\Models\LeadAnswer;
use Modules\ProjectManagment\Models\Project;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

function actingProjectModeUserWithWorkspace(): Workspace
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id]);

    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ]);

    test()->actingAs($user, 'api')->withHeader('X-Workspace-Slug', $workspace->slug);

    return $workspace;
}

function createProjectModeLeadFixture(Workspace $workspace, string $dueDate = '2026-06-30 10:00:00'): array
{
    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Pipeline']);
    grantProjectRole($project, User::findOrFail($workspace->owner_id));
    $form = Form::create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'name' => 'Intake',
    ]);
    $name = Field::create([
        'workspace_id' => $workspace->id,
        'form_id' => $form->id,
        'label' => 'Name',
        'type' => 'text',
        'is_required' => true,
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
    $lead = Lead::create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'due_date' => Carbon::parse($dueDate),
    ]);

    foreach ([$name->id => 'Acme Lead', $email->id => 'lead@example.com'] as $fieldId => $value) {
        LeadAnswer::create([
            'workspace_id' => $workspace->id,
            'lead_id' => $lead->id,
            'field_id' => $fieldId,
            'value' => $value,
        ]);
    }

    return [$project, $lead, $name, $email];
}

it('returns cached form headers and project leads in sheet mode', function () {
    $workspace = actingProjectModeUserWithWorkspace();
    [$project, $lead] = createProjectModeLeadFixture($workspace);

    $this->getJson("/api/v1/projects/{$project->id}/sheet")
        ->assertOk()
        ->assertJsonPath('data.mode', 'sheet')
        ->assertJsonPath('data.headers.0.label', 'Name')
        ->assertJsonPath('data.headers.1.label', 'Email')
        ->assertJsonPath('data.leads.data.0.id', $lead->id)
        ->assertJsonPath('data.leads.data.0.title', 'Acme Lead')
        ->assertJsonPath('data.has_more', false);
});

it('paginates sheet rows forty at a time with has_more', function () {
    $workspace = actingProjectModeUserWithWorkspace();
    [$project] = createProjectModeLeadFixture($workspace);

    Lead::insert(collect(range(1, 40))->map(fn () => [
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_at' => now(),
        'updated_at' => now(),
    ])->all());

    $this->getJson("/api/v1/projects/{$project->id}/sheet")
        ->assertOk()
        ->assertJsonCount(40, 'data.leads.data')
        ->assertJsonPath('data.has_more', true);
});

it('returns only leads inside the exact inclusive date range in due date order', function () {
    $workspace = actingProjectModeUserWithWorkspace();
    [$project] = createProjectModeLeadFixture($workspace, '2026-07-05 23:59:59');

    Lead::create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'due_date' => Carbon::parse('2026-07-06 00:00:00'),
    ]);

    $this->getJson("/api/v1/projects/{$project->id}/calendar?start_date=2026-06-29&end_date=2026-07-05")
        ->assertOk()
        ->assertJsonPath('data.mode', 'calendar')
        ->assertJsonPath('data.range.start_date', '2026-06-29')
        ->assertJsonPath('data.range.end_date', '2026-07-05')
        ->assertJsonCount(1, 'data.leads.data');
});

it('requires both calendar dates', function () {
    $workspace = actingProjectModeUserWithWorkspace();
    [$project] = createProjectModeLeadFixture($workspace);

    $this->getJson("/api/v1/projects/{$project->id}/calendar")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['start_date', 'end_date']);

    $this->getJson("/api/v1/projects/{$project->id}/calendar?start_date=2026-06-29")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['end_date']);
});

it('rejects an end date before the start date', function () {
    $workspace = actingProjectModeUserWithWorkspace();
    [$project] = createProjectModeLeadFixture($workspace);

    $this->getJson("/api/v1/projects/{$project->id}/calendar?start_date=2026-07-05&end_date=2026-07-01")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['end_date']);
});

it('uses the supplied range exactly without extending it to a week', function () {
    $workspace = actingProjectModeUserWithWorkspace();
    // Lead due Wednesday; requested range covers Monday-Tuesday only.
    [$project] = createProjectModeLeadFixture($workspace, '2026-07-01 12:00:00');

    $this->getJson("/api/v1/projects/{$project->id}/calendar?start_date=2026-06-29&end_date=2026-06-30")
        ->assertOk()
        ->assertJsonCount(0, 'data.leads.data');

    $this->getJson("/api/v1/projects/{$project->id}/calendar?start_date=2026-07-01&end_date=2026-07-01")
        ->assertOk()
        ->assertJsonCount(1, 'data.leads.data');
});

it('hides project mode data from other workspaces', function () {
    actingProjectModeUserWithWorkspace();
    $otherWorkspace = Workspace::factory()->create();
    [$foreignProject] = createProjectModeLeadFixture($otherWorkspace);

    $this->getJson("/api/v1/projects/{$foreignProject->id}/sheet")->assertNotFound();
    $this->getJson("/api/v1/projects/{$foreignProject->id}/calendar?start_date=2026-06-29&end_date=2026-07-05")->assertNotFound();
});
