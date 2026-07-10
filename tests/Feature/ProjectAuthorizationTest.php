<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Models\ProjectMember;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

/**
 * Builds a workspace with a project (admin owner), then authenticates a
 * second workspace user holding the given project role (null = non-member).
 */
function actAsProjectRole(?string $role): array
{
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $owner->id]);
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ]);

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Guarded']);
    ProjectMember::create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'user_id' => $owner->id,
        'role' => ProjectMember::ROLE_ADMIN,
    ]);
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

    $actor = User::factory()->create();
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $actor->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
    ]);

    if ($role !== null) {
        ProjectMember::create([
            'workspace_id' => $workspace->id,
            'project_id' => $project->id,
            'user_id' => $actor->id,
            'role' => $role,
        ]);
    }

    test()->actingAs($actor, 'api')->withHeader('X-Workspace-Slug', $workspace->slug);

    return [$project, $title, $actor, $workspace];
}

it('blocks a workspace member without project membership from reading a project', function () {
    [$project] = actAsProjectRole(null);

    $this->getJson("/api/v1/projects/{$project->id}")->assertForbidden();
    $this->getJson("/api/v1/projects/{$project->id}/leads")->assertForbidden();
    $this->getJson("/api/v1/projects/{$project->id}/form")->assertForbidden();
});

it('lists only projects where the user is a member', function () {
    actAsProjectRole(null);

    $this->getJson('/api/v1/projects')->assertOk()->assertJsonCount(0, 'data');
});

it('lets a guest read but not mutate', function () {
    [$project, $title] = actAsProjectRole(ProjectMember::ROLE_GUEST);

    $this->getJson("/api/v1/projects/{$project->id}")->assertOk();
    $this->getJson("/api/v1/projects/{$project->id}/leads")->assertOk();
    $this->getJson("/api/v1/projects/{$project->id}/form")->assertOk();
    $this->getJson("/api/v1/projects/{$project->id}/sheet")->assertOk();
    $this->getJson("/api/v1/projects/{$project->id}/members")->assertOk();

    $this->postJson("/api/v1/projects/{$project->id}/leads", ['answers' => []])->assertForbidden();
    $this->putJson("/api/v1/projects/{$project->id}", ['title' => 'Nope'])->assertForbidden();
    $this->postJson("/api/v1/projects/{$project->id}/fields", ['label' => 'X', 'type' => 'text'])->assertForbidden();
});

it('lets a member manage leads but not fields, members, or the project', function () {
    [$project, $title, $actor] = actAsProjectRole(ProjectMember::ROLE_MEMBER);

    $leadId = $this->postJson("/api/v1/projects/{$project->id}/leads", ['answers' => []])
        ->assertCreated()->json('data.id');

    $this->putJson("/api/v1/projects/{$project->id}/leads/{$leadId}", ['answers' => []])
        ->assertOk();

    $this->deleteJson("/api/v1/projects/{$project->id}/leads/{$leadId}")->assertForbidden();
    $this->putJson("/api/v1/projects/{$project->id}", ['title' => 'Nope'])->assertForbidden();
    $this->postJson("/api/v1/projects/{$project->id}/fields", ['label' => 'X', 'type' => 'text'])->assertForbidden();
    $this->postJson("/api/v1/projects/{$project->id}/members", ['user_id' => $actor->id])->assertForbidden();
    $this->deleteJson("/api/v1/projects/{$project->id}")->assertForbidden();
});

it('lets an admin manage the project fully', function () {
    [$project, $title, $actor, $workspace] = actAsProjectRole(ProjectMember::ROLE_ADMIN);

    $this->putJson("/api/v1/projects/{$project->id}", ['title' => 'Renamed'])->assertOk();

    $this->postJson("/api/v1/projects/{$project->id}/fields", [
        'label' => 'Extra',
        'type' => 'text',
    ])->assertCreated();

    $newcomer = User::factory()->create();
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $newcomer->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
    ]);
    $this->postJson("/api/v1/projects/{$project->id}/members", ['user_id' => $newcomer->id])
        ->assertCreated();

    $leadId = $this->postJson("/api/v1/projects/{$project->id}/leads", ['answers' => []])
        ->assertCreated()->json('data.id');
    $this->deleteJson("/api/v1/projects/{$project->id}/leads/{$leadId}")->assertOk();

    $this->deleteJson("/api/v1/projects/{$project->id}")->assertOk();
});
