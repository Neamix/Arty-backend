<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Models\Lead;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Models\ProjectMember;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

function createCommentFixture(string $projectRole = ProjectMember::ROLE_MEMBER): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id]);
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
    ]);
    test()->actingAs($user, 'api')->withHeader('X-Workspace-Slug', $workspace->slug);

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Comments']);
    grantProjectRole($project, $user, $projectRole);
    Form::create(['workspace_id' => $workspace->id, 'project_id' => $project->id]);
    $lead = Lead::create(['workspace_id' => $workspace->id, 'project_id' => $project->id]);

    return [$user, $workspace, $project, $lead];
}

it('creates a top-level comment and lists it with author info', function () {
    [$user, , $project, $lead] = createCommentFixture();

    $this->postJson("/api/v1/projects/{$project->id}/leads/{$lead->id}/comments", [
        'body' => 'First comment',
    ])->assertCreated()
        ->assertJsonPath('data.body', 'First comment')
        ->assertJsonPath('data.parent_id', null);

    $this->getJson("/api/v1/projects/{$project->id}/leads/{$lead->id}/comments")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.user.id', $user->id);
});

it('creates a reply linked to its parent', function () {
    [, , $project, $lead] = createCommentFixture();

    $parentId = $this->postJson("/api/v1/projects/{$project->id}/leads/{$lead->id}/comments", [
        'body' => 'Parent',
    ])->json('data.id');

    $this->postJson("/api/v1/projects/{$project->id}/leads/{$lead->id}/comments", [
        'body' => 'Child',
        'parent_id' => $parentId,
    ])->assertCreated()
        ->assertJsonPath('data.parent_id', $parentId);
});

it('rejects a reply to a comment from another lead', function () {
    [, $workspace, $project, $lead] = createCommentFixture();

    $otherLead = Lead::create(['workspace_id' => $workspace->id, 'project_id' => $project->id]);
    $foreignParentId = $this->postJson("/api/v1/projects/{$project->id}/leads/{$otherLead->id}/comments", [
        'body' => 'Elsewhere',
    ])->json('data.id');

    $this->postJson("/api/v1/projects/{$project->id}/leads/{$lead->id}/comments", [
        'body' => 'Nope',
        'parent_id' => $foreignParentId,
    ])->assertUnprocessable();
});

it('requires a non-empty body', function () {
    [, , $project, $lead] = createCommentFixture();

    $this->postJson("/api/v1/projects/{$project->id}/leads/{$lead->id}/comments", [
        'body' => '',
    ])->assertUnprocessable();
});

it('lets a guest read comments but not create them', function () {
    [, , $project, $lead] = createCommentFixture(ProjectMember::ROLE_GUEST);

    $this->getJson("/api/v1/projects/{$project->id}/leads/{$lead->id}/comments")->assertOk();

    $this->postJson("/api/v1/projects/{$project->id}/leads/{$lead->id}/comments", [
        'body' => 'Blocked',
    ])->assertForbidden();
});

it('orders comments by creation time', function () {
    [, , $project, $lead] = createCommentFixture();

    $this->postJson("/api/v1/projects/{$project->id}/leads/{$lead->id}/comments", ['body' => 'One']);
    $this->postJson("/api/v1/projects/{$project->id}/leads/{$lead->id}/comments", ['body' => 'Two']);

    $bodies = collect($this->getJson("/api/v1/projects/{$project->id}/leads/{$lead->id}/comments")
        ->assertOk()->json('data'))->pluck('body')->all();

    expect($bodies)->toBe(['One', 'Two']);
});
