<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Models\Project;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

function createCacheFixture(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $user->id]);
    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ]);
    test()->actingAs($user, 'api')->withHeader('X-Workspace-Slug', $workspace->slug);

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Cache Safety']);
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

    return [$workspace, $project, $form, $title];
}

it('uses workspace-namespaced cache keys', function () {
    [$workspace, $project] = createCacheFixture();

    $this->getJson("/api/v1/projects/{$project->id}/form")->assertOk();
    expect(Cache::get("workspace:{$workspace->id}:project:{$project->id}:form"))->toBeArray();

    $leadId = $this->postJson("/api/v1/projects/{$project->id}/leads", ['answers' => []])
        ->assertCreated()->json('data.id');
    expect(Cache::get("workspace:{$workspace->id}:lead:{$leadId}:values"))->toBeArray();
});

it('does not refresh the form cache when a field mutation rolls back', function () {
    [$workspace, $project, , $title] = createCacheFixture();

    $this->getJson("/api/v1/projects/{$project->id}/form")->assertOk();
    $key = "workspace:{$workspace->id}:project:{$project->id}:form";
    expect(collect(Cache::get($key)['fields'])->firstWhere('id', $title->id)['label'])->toBe('Name');

    DB::beginTransaction();
    $title->update(['label' => 'Uncommitted']);
    DB::rollBack();

    expect(collect(Cache::get($key)['fields'])->firstWhere('id', $title->id)['label'])->toBe('Name');
});

it('does not refresh the lead cache when a lead mutation rolls back', function () {
    [$workspace, $project] = createCacheFixture();

    $leadId = $this->postJson("/api/v1/projects/{$project->id}/leads", ['answers' => []])
        ->assertCreated()->json('data.id');
    $key = "workspace:{$workspace->id}:lead:{$leadId}:values";
    expect(Cache::get($key)['due_date'])->toBeNull();

    DB::beginTransaction();
    Modules\ProjectManagment\Models\Lead::findOrFail($leadId)->update(['due_date' => '2026-08-01 00:00:00']);
    DB::rollBack();

    expect(Cache::get($key)['due_date'])->toBeNull();
});
