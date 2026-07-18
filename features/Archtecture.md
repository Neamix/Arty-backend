# Project Management Architecture Rules

**Framework:** Laravel  
**Module:** `Modules/ProjectManagment`  
**Status:** Mandatory implementation rules  
**Applies to:** Controllers, Form Requests, Services, Repositories, Models, Events, Jobs, Cache operations, and tests

---

## 1. Purpose

This document defines the mandatory architecture rules for the Project Management module.

The implementation must follow this dependency direction:

```text
HTTP Request
    ↓
Form Request
    ↓
Controller
    ↓
Application Service
    ↓
Repository
    ↓
Eloquent Model / Database
```

Cross-cutting concerns:

```text
Application Service
    ├── Authorization result
    ├── Database transaction
    ├── Domain action log
    ├── Cache refresh
    └── After-commit events
```

The architecture must guarantee:

- All request validation is implemented in Laravel Form Requests.
- Controllers contain no validation or business logic.
- Any business action with two or more database mutations uses a transaction.
- Every business action is recorded through the Action Log Service.
- Cache and external side effects run only after a successful database commit.
- Workspace isolation is never bypassed accidentally.
- Services are the only layer allowed to orchestrate a complete business action.

---

## 2. Layer Responsibilities

## 2.1 Form Requests

All HTTP validation and request authorization must live in dedicated Form Request classes.

A Controller must never call:

```php
$request->validate([...]);
```

A Controller must never contain inline validation such as:

```php
if (! isset($data['title'])) {
    throw ValidationException::withMessages(...);
}
```

Each mutation endpoint must have its own Form Request.

Examples:

```text
StoreProjectRequest
UpdateProjectRequest
StoreFieldRequest
UpdateFieldRequest
StoreLeadRequest
UpdateLeadRequest
StoreCommentRequest
AddProjectMemberRequest
UpdateProjectMemberRoleRequest
CalendarBoardRequest
ProjectIndexRequest
```

Form Requests are responsible for:

- Input shape
- Required and optional fields
- Primitive type validation
- Enum validation
- Array structure validation
- Date format validation
- Cross-field request validation
- Request-level authorization
- Converting validated input into a predictable payload

Example:

```php
<?php

declare(strict_types=1);

namespace Modules\ProjectManagment\Http\Requests\Project;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'avatar_name' => ['nullable', 'string', 'max:255'],

            'fields' => ['required', 'array', 'min:1'],
            'fields.*.label' => ['required', 'string', 'max:255'],
            'fields.*.type' => [
                'required',
                Rule::enum(\Modules\ProjectManagment\Enums\FieldType::class),
            ],
            'fields.*.is_required' => ['sometimes', 'boolean'],
            'fields.*.is_title' => ['sometimes', 'boolean'],
            'fields.*.sort_order' => ['required', 'integer', 'min:0'],
            'fields.*.default_value' => ['nullable'],
            'fields.*.options' => ['sometimes', 'array'],
            'fields.*.options.*.label' => ['required_with:fields.*.options', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                $fields = $this->input('fields', []);

                $titleFields = collect($fields)
                    ->filter(fn (array $field): bool => (bool) ($field['is_title'] ?? false));

                if ($titleFields->count() !== 1) {
                    $validator->errors()->add(
                        'fields',
                        'Exactly one field must be marked as the title field.'
                    );
                }
            },
        ];
    }
}
```

### Form Request Boundaries

Form Requests validate input.

They must not:

- Query repositories directly unless using an approved custom validation rule.
- Create or update models.
- Open transactions.
- Write logs.
- Refresh cache.
- Dispatch business events.
- contain multi-step business workflows.

Business invariants that depend on current persisted state belong in the Application Service.

Examples:

- The last project admin cannot be demoted.
- A submitted field belongs to the project's active form.
- A parent comment belongs to the same lead.
- A project still has at least one admin after removal.
- A field option is active and belongs to the submitted field.

These checks happen in the Service, even when a Form Request performs basic existence validation.

---

## 2.2 Controllers

Controllers are thin HTTP adapters.

A Controller may only:

1. Receive route-bound models and a Form Request.
2. Read validated data.
3. Call one Application Service method.
4. Return an API Resource or an empty response.

Example:

```php
<?php

declare(strict_types=1);

namespace Modules\ProjectManagment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\ProjectManagment\Application\Projects\CreateProjectService;
use Modules\ProjectManagment\Http\Requests\Project\StoreProjectRequest;
use Modules\ProjectManagment\Http\Resources\ProjectResource;

final class ProjectController
{
    public function store(
        StoreProjectRequest $request,
        CreateProjectService $service,
    ): JsonResponse {
        $project = $service->execute(
            actor: $request->user(),
            data: $request->validated(),
        );

        return (new ProjectResource($project))
            ->response()
            ->setStatusCode(201);
    }
}
```

Controllers must not:

- Use `DB::transaction`.
- Query Eloquent models directly.
- Call repositories directly.
- Contain validation.
- Contain authorization decisions beyond Form Request or Policy calls.
- Write action logs directly.
- Refresh cache.
- Dispatch business events.
- Coordinate multiple services.

One HTTP action should call one top-level Application Service.

---

## 2.3 Application Services

Application Services own business actions.

Every create, update, delete, assign, move, publish, restore, or membership action must be implemented as a dedicated service.

Examples:

```text
CreateProjectService
UpdateProjectService
DeleteProjectService
CreateFieldService
UpdateFieldService
DeleteFieldService
CreateLeadService
UpdateLeadService
DeleteLeadService
CreateCommentService
AddProjectMemberService
ChangeProjectMemberRoleService
RemoveProjectMemberService
```

A Service is responsible for:

- Business invariants
- Orchestration
- Transaction boundaries
- Repository calls
- Action Log Service calls
- After-commit events
- Cache refresh coordination
- Returning the final domain result

Example:

```php
<?php

declare(strict_types=1);

namespace Modules\ProjectManagment\Application\Projects;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Modules\Audit\Contracts\ActionLogService;
use Modules\ProjectManagment\Events\ProjectCreated;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Repositories\FormRepository;
use Modules\ProjectManagment\Repositories\ProjectMemberRepository;
use Modules\ProjectManagment\Repositories\ProjectRepository;

final class CreateProjectService
{
    public function __construct(
        private readonly DatabaseManager $database,
        private readonly ProjectRepository $projects,
        private readonly ProjectMemberRepository $members,
        private readonly FormRepository $forms,
        private readonly ActionLogService $actionLog,
        private readonly Dispatcher $events,
    ) {
    }

    public function execute(object $actor, array $data): Project
    {
        $project = $this->database->transaction(function () use ($actor, $data): Project {
            $project = $this->projects->create([
                'workspace_id' => $actor->active_workspace_id,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'avatar_name' => $data['avatar_name'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            $this->members->createAdmin(
                project: $project,
                user: $actor,
            );

            $this->forms->createWithFields(
                project: $project,
                fields: $data['fields'],
            );

            $this->actionLog->record(
                action: 'project.created',
                actor: $actor,
                subject: $project,
                metadata: [
                    'title' => $project->title,
                ],
            );

            return $project;
        });

        $this->events->dispatch(new ProjectCreated($project));

        return $project->refresh();
    }
}
```

---

## 3. Transaction Rules

## 3.1 Mandatory Transaction Rule

A database transaction is mandatory when one business action performs two or more database mutations.

Database mutations include:

- `INSERT`
- `UPDATE`
- `DELETE`
- Pivot attach, detach, or sync
- Bulk insert or update
- Increment or decrement
- Writing an audit or action log to the database

Examples requiring a transaction:

```text
Create Project
- Insert project
- Insert creator membership
- Insert form
- Insert fields
- Insert field options
- Insert action log
```

```text
Update Lead
- Update lead
- Upsert lead answers
- Delete removed answers
- Insert action log
```

```text
Remove Project Member
- Delete membership
- Insert action log
```

Because removing a member and writing the action log are two mutations, the operation must use a transaction.

## 3.2 Single Mutation Rule

A transaction is optional when the full business action performs exactly one database mutation and no database-backed action log is written.

However, because every mutation action in this module must use the Action Log Service, most write actions will contain at least two database writes and therefore must use a transaction.

For consistency, mutation services should normally use a transaction even when the current implementation appears to contain one main domain write.

## 3.3 Read Queries

Multiple read-only queries do not require a transaction by default.

Example:

```text
Read project
Read form
Read paginated leads
```

Do not open transactions merely because a request executes two SELECT queries.

Use a read transaction only when a consistent database snapshot is explicitly required.

## 3.4 Transaction Ownership

Only Application Services may open business transactions.

Repositories must not open transactions.

Controllers must not open transactions.

Form Requests must not open transactions.

Models and observers must not open transactions.

A nested service must not start an independent transaction when called inside another business transaction. Prefer one top-level service that owns the complete unit of work.

## 3.5 Side Effects and Commit Timing

The following must not happen before the transaction successfully commits:

- Sending email
- Sending SMS
- Push notifications
- Webhooks
- Queue dispatches that may run immediately
- Cache refreshes
- Search-index updates
- External API calls
- Analytics events sent outside the database

Use:

- `DB::afterCommit`
- Events implementing after-commit behavior
- Queued listeners configured after commit
- Explicit code after `DB::transaction` returns

Example:

```php
$lead = DB::transaction(function () use ($data): Lead {
    $lead = $this->leads->create($data);
    $this->answers->sync($lead, $data['answers']);

    $this->actionLog->record(
        action: 'lead.created',
        actor: $actor,
        subject: $lead,
    );

    return $lead;
});

$this->leadCache->refresh($lead);
$this->events->dispatch(new LeadCreated($lead));
```

If cache refresh or event delivery must be guaranteed, use the Outbox Pattern instead of relying only on in-process after-commit execution.

---

## 4. Action Log Service

Every business action must use the Action Log Service.

The Action Log Service is a mandatory dependency of every mutation service.

Recommended contract:

```php
<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

use Illuminate\Database\Eloquent\Model;

interface ActionLogService
{
    public function record(
        string $action,
        object $actor,
        Model $subject,
        array $metadata = [],
        ?array $before = null,
        ?array $after = null,
    ): void;
}
```

Recommended action names:

```text
project.created
project.updated
project.deleted
project.restored

project_member.added
project_member.role_changed
project_member.removed

form.updated

field.created
field.updated
field.deleted
field.title_changed

field_option.created
field_option.updated
field_option.deactivated

lead.created
lead.updated
lead.deleted
lead.restored
lead.due_date_changed

comment.created
comment.replied
```

### Required Log Data

Each action log should contain:

- `workspace_id`
- `actor_id`
- `actor_type`
- `action`
- `subject_id`
- `subject_type`
- `project_id` when applicable
- `request_id` or correlation ID
- `before` state when applicable
- `after` state when applicable
- safe metadata
- IP address when appropriate
- user agent when appropriate
- timestamp

### Log Safety

Never log:

- Passwords
- Access tokens
- API secrets
- Full authorization headers
- Sensitive `.env` values
- Uploaded file contents
- Unfiltered request payloads
- Personal data that is not required for auditing

Metadata must be explicitly constructed.

Do not use:

```php
$this->actionLog->record(metadata: request()->all());
```

Use:

```php
$this->actionLog->record(
    action: 'project.updated',
    actor: $actor,
    subject: $project,
    before: $before,
    after: $project->only(['title', 'description', 'avatar_name']),
);
```

### Transaction Relationship

If the action log is stored in the same database, it must be written inside the same transaction as the domain mutation.

This guarantees:

```text
Domain action succeeds + log succeeds
or
Domain action rolls back + log rolls back
```

If the Action Log Service writes to an external system, write an outbox record inside the transaction and deliver it after commit.

### Failed Action Logging

A failed business action should not create a successful action log.

Operational failures may be written to the normal application logger:

```php
Log::error('project.create_failed', [...]);
```

This is different from the domain Action Log Service.

---

## 5. Repositories

Repositories own database access.

They may:

- Create model records
- Update model records
- Delete or restore model records
- Build Eloquent queries
- Apply filters
- Load relationships
- Lock rows when requested by a Service
- Perform bulk inserts and upserts

They must not:

- Open transactions
- Make authorization decisions
- Validate HTTP input
- Call the Action Log Service
- Dispatch domain events
- Refresh cache
- Call external APIs
- Read directly from the HTTP request

Example:

```php
<?php

declare(strict_types=1);

namespace Modules\ProjectManagment\Repositories;

use Modules\ProjectManagment\Models\Project;

final class ProjectRepository
{
    public function __construct(
        private readonly Project $model,
    ) {
    }

    public function create(array $attributes): Project
    {
        return $this->model->newQuery()->create($attributes);
    }

    public function update(Project $project, array $attributes): Project
    {
        $project->fill($attributes);
        $project->save();

        return $project->refresh();
    }

    public function lockForUpdate(int $projectId): Project
    {
        return $this->model
            ->newQuery()
            ->whereKey($projectId)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
```

---

## 6. Models

Models contain:

- Relationships
- Casts
- Enums
- Accessors and mutators
- Small query scopes
- Workspace scoping
- Soft-delete behavior

Models must not contain complete use cases.

Avoid:

```php
$project->createWithFormAndMembers($data);
```

Prefer:

```php
$createProjectService->execute($actor, $data);
```

Models must not:

- Resolve services through `app()`
- Dispatch complex workflows
- Open transactions
- Perform HTTP validation
- Write audit logs directly
- Refresh cache directly

---

## 7. Authorization

Use Laravel Policies and Form Request `authorize()` methods.

Recommended flow:

```text
Route model binding with workspace scope
    ↓
Form Request authorize()
    ↓
Controller
    ↓
Service re-checks critical business invariants
```

Policies answer capability questions such as:

- Can this user create a project?
- Can this member update a lead?
- Can this admin remove another member?
- Can this user manage form fields?

Services enforce state-dependent invariants such as:

- The last admin cannot be removed.
- The field belongs to the project's form.
- The parent comment belongs to the same lead.
- The selected option is active.

Authorization must run before mutations.

---

## 8. Example: Update Lead Action

This action performs multiple database mutations:

- Update lead
- Synchronize answers
- Write action log

It must use one transaction.

```php
<?php

declare(strict_types=1);

namespace Modules\ProjectManagment\Application\Leads;

use Illuminate\Database\DatabaseManager;
use Modules\Audit\Contracts\ActionLogService;
use Modules\ProjectManagment\Cache\LeadCache;
use Modules\ProjectManagment\Models\Lead;
use Modules\ProjectManagment\Repositories\LeadAnswerRepository;
use Modules\ProjectManagment\Repositories\LeadRepository;

final class UpdateLeadService
{
    public function __construct(
        private readonly DatabaseManager $database,
        private readonly LeadRepository $leads,
        private readonly LeadAnswerRepository $answers,
        private readonly LeadCache $cache,
        private readonly ActionLogService $actionLog,
    ) {
    }

    public function execute(
        object $actor,
        Lead $lead,
        array $data,
    ): Lead {
        $before = [
            'due_date' => $lead->due_date?->toDateString(),
            'answers' => $this->answers->valueMap($lead),
        ];

        $updatedLead = $this->database->transaction(
            function () use ($actor, $lead, $data, $before): Lead {
                $updatedLead = $this->leads->update(
                    lead: $lead,
                    attributes: [
                        'due_date' => $data['due_date'] ?? $lead->due_date,
                    ],
                );

                if (array_key_exists('answers', $data)) {
                    $this->answers->sync(
                        lead: $updatedLead,
                        answers: $data['answers'],
                    );
                }

                $after = [
                    'due_date' => $updatedLead->due_date?->toDateString(),
                    'answers' => $this->answers->valueMap($updatedLead),
                ];

                $this->actionLog->record(
                    action: 'lead.updated',
                    actor: $actor,
                    subject: $updatedLead,
                    before: $before,
                    after: $after,
                );

                return $updatedLead;
            }
        );

        $this->cache->refresh($updatedLead);

        return $updatedLead->refresh();
    }
}
```

Controller:

```php
public function update(
    UpdateLeadRequest $request,
    Project $project,
    Lead $lead,
    UpdateLeadService $service,
): LeadResource {
    return new LeadResource(
        $service->execute(
            actor: $request->user(),
            lead: $lead,
            data: $request->validated(),
        )
    );
}
```

The Controller performs no validation, query orchestration, transaction, logging, or cache management.

---

## 9. Example: Remove Project Member Safely

The last-admin rule requires row locking to avoid concurrent requests removing the final administrators at the same time.

```php
public function execute(
    object $actor,
    Project $project,
    ProjectMember $member,
): void {
    $this->database->transaction(function () use ($actor, $project, $member): void {
        $lockedMember = $this->members->lockForUpdate($member->getKey());

        $adminCount = $this->members->countAdminsForUpdate($project);

        if ($lockedMember->role->isAdmin() && $adminCount <= 1) {
            throw ValidationException::withMessages([
                'member' => 'The last project admin cannot be removed.',
            ]);
        }

        $this->members->delete($lockedMember);

        $this->actionLog->record(
            action: 'project_member.removed',
            actor: $actor,
            subject: $lockedMember,
            metadata: [
                'project_id' => $project->getKey(),
                'removed_user_id' => $lockedMember->user_id,
            ],
        );
    });
}
```

The Form Request validates the route and input shape.

The Service enforces the current database-state invariant.

---

## 10. Exceptions and API Errors

Use domain-specific exceptions or Laravel validation exceptions for expected business failures.

Examples:

```text
LastProjectAdminException
FieldDoesNotBelongToProjectException
InactiveFieldOptionException
InvalidLeadAnswerException
ParentCommentDoesNotBelongToLeadException
```

Map exceptions to consistent API responses.

Recommended status codes:

- `422` for valid request shape but invalid business state
- `403` for known resource without permission
- `404` for foreign-workspace or hidden-resource access
- `409` for concurrency or state conflicts where appropriate

Do not return raw database exceptions to the client.

---

## 11. Events, Jobs, and Cache

Events represent something that already happened.

Examples:

```text
ProjectCreated
ProjectUpdated
LeadCreated
LeadUpdated
ProjectMemberRemoved
```

Events must be dispatched after the database transaction commits.

Jobs triggered by domain events must be configured to run after commit.

Cache refreshes happen after commit.

Observers may be used for simple isolated model changes, but they must not replace the Application Service orchestration.

Do not depend on observers for bulk `insert`, `upsert`, or query-builder updates, because those operations do not dispatch normal Eloquent model events.

---

## 12. Directory Structure

Recommended structure:

```text
Modules/ProjectManagment/
├── Application/
│   ├── Projects/
│   │   ├── CreateProjectService.php
│   │   ├── UpdateProjectService.php
│   │   └── DeleteProjectService.php
│   ├── Leads/
│   ├── Fields/
│   ├── Comments/
│   └── Members/
├── Cache/
├── Contracts/
├── Enums/
├── Events/
├── Exceptions/
├── Http/
│   ├── Controllers/
│   ├── Requests/
│   │   ├── Project/
│   │   ├── Lead/
│   │   ├── Field/
│   │   ├── Comment/
│   │   └── Member/
│   └── Resources/
├── Models/
├── Policies/
├── Repositories/
├── Rules/
├── database/
│   ├── factories/
│   ├── migrations/
│   └── seeders/
├── routes/
└── tests/
    ├── Feature/
    └── Unit/
```

The Action Log Service may live in a shared audit module:

```text
Modules/Audit/
├── Contracts/ActionLogService.php
├── Services/DatabaseActionLogService.php
├── Models/ActionLog.php
└── database/migrations/
```

---

## 13. Testing Requirements

Every mutation service must have tests proving:

- Validation happens through its Form Request.
- Unauthorized requests do not reach the Service.
- All database changes roll back when a later mutation fails.
- The Action Log Service is called for successful actions.
- A successful domain mutation and its database log are committed together.
- A failed mutation does not leave a successful action log.
- Cache refresh happens only after commit.
- Events are not dispatched for rolled-back actions.
- Workspace isolation is preserved.

Example transaction test:

```php
public function test_project_creation_rolls_back_when_form_creation_fails(): void
{
    $this->mock(FormRepository::class)
        ->shouldReceive('createWithFields')
        ->once()
        ->andThrow(new RuntimeException('Form failure'));

    $response = $this->postJson('/v1/projects', $this->validPayload());

    $response->assertServerError();

    $this->assertDatabaseCount('projects', 0);
    $this->assertDatabaseCount('project_members', 0);
    $this->assertDatabaseCount('forms', 0);
    $this->assertDatabaseCount('action_logs', 0);
}
```

Example log test:

```php
public function test_creating_a_lead_records_an_action_log(): void
{
    $this->postJson(
        "/v1/projects/{$this->project->id}/leads",
        $this->validLeadPayload(),
    )->assertCreated();

    $this->assertDatabaseHas('action_logs', [
        'workspace_id' => $this->workspace->id,
        'actor_id' => $this->user->id,
        'action' => 'lead.created',
    ]);
}
```

---

## 14. Codex Implementation Rules

Codex must follow these rules for every task:

1. Read this architecture file before editing.
2. Put all request validation in a dedicated Form Request.
3. Do not use `$request->validate()` in Controllers.
4. Do not query Eloquent models directly from Controllers.
5. Implement each mutation as a dedicated Application Service.
6. Use one database transaction for every action with two or more database mutations.
7. Treat the database action log as a mutation when deciding whether a transaction is required.
8. Inject and call the Action Log Service for every successful business mutation.
9. Write database-backed action logs inside the same transaction.
10. Run cache refreshes, external calls, events, and jobs only after commit.
11. Keep repositories free of transaction, logging, authorization, and HTTP concerns.
12. Add rollback and action-log tests for every mutation workflow.
13. Do not claim completion until focused tests, full relevant tests, and formatting pass.
14. Do not modify this architecture unless explicitly requested.

---

## 15. Definition of Done

A business action is complete only when:

- It has a dedicated Form Request for HTTP validation.
- It has a dedicated Application Service.
- The Controller is thin.
- Repository calls are isolated from HTTP concerns.
- Two or more database mutations are wrapped in one transaction.
- The Action Log Service records the successful action.
- Database-backed logs share the same transaction.
- Cache and external side effects happen after commit.
- Failure tests prove complete rollback.
- Authorization and workspace isolation tests pass.
- Formatting and static analysis pass.
- No unrelated files are changed.