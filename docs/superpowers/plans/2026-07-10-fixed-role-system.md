# Fixed Role System (superadmin / admin / member) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the spatie role-permission system with three fixed workspace roles (`superadmin`, `admin`, `member`) stored as a string on `workspace_members`.

**Architecture:** Modular monolith (nwidart/laravel-modules), Controller → Service → Repository → Model. Roles become a string column + constants on `WorkspaceMember`; authorization stays in FormRequests (`authorize()` + `after()` hooks with method-injected repositories). Spatie package, roles/permissions tables, and role CRUD endpoints are deleted.

**Tech Stack:** Laravel 13, PHP 8.4, Pest 4, Passport, MySQL (Docker service `api`).

**Spec:** `docs/superpowers/specs/2026-07-10-fixed-role-system-design.md`

## Global Constraints

- Run artisan/composer inside the container: `docker compose exec api <cmd>` (service name `api`).
- Tests: `docker compose exec api php artisan test --compact --filter=<name>`.
- After modifying PHP files, run `docker compose exec api vendor/bin/pint --dirty --format agent`.
- Constructor property promotion DI only; no `app()`/`resolve()` inside layers. FormRequests get dependencies via method injection on `authorize()`/`after()`.
- Explicit routes with verbs + `->name()`; no `apiResource`.
- Every filter input validated by a FormRequest before reaching `scopeFilter`.
- Strings over PHP enums (project convention — see OTP refactor commit 659f9d5).
- Do NOT delete tests without the plan saying so (role CRUD tests are explicitly deleted here — approved in spec).

---

### Task 1: Delete role CRUD + permission endpoints

Removes the custom role/permission feature surface. The spatie package and `roles` table stay until Task 3 (invitations still FK to `roles` until Task 2).

**Files:**
- Delete: `Modules/UserManagement/app/Http/Controllers/RoleController.php`
- Delete: `Modules/UserManagement/app/Http/Controllers/PermissionController.php`
- Delete: `Modules/UserManagement/app/Services/RoleService.php`
- Delete: `Modules/UserManagement/app/Repositories/RoleRepository.php`
- Delete: `Modules/UserManagement/app/Http/Resources/RoleResource.php`
- Delete: `Modules/UserManagement/app/Http/Requests/StoreRoleRequest.php`
- Delete: `Modules/UserManagement/app/Http/Requests/UpdateRoleRequest.php`
- Delete: `Modules/UserManagement/app/Http/Requests/FilterRoleRequest.php`
- Delete: `Modules/UserManagement/app/Http/Requests/DeleteRoleRequest.php`
- Delete: `Modules/UserManagement/app/Support/PermissionRegistry.php`
- Delete: `tests/Feature/RoleCrudTest.php`
- Modify: `Modules/UserManagement/routes/api.php`
- Modify: `Modules/UserManagement/app/Repositories/WorkspaceMemberRepository.php` (remove `existsForRole`)
- Modify: `tests/Feature/VerifiedEmailMiddlewareTest.php`
- Modify: `tests/Feature/WorkspaceMembersTest.php` (remove role-CRUD test)

**Interfaces:**
- Consumes: nothing from other tasks.
- Produces: `WorkspaceMemberRepository` without `existsForRole()`; routes file without `roles/*` and `permissions` routes.
- NOTE: `RoleResource.php` is NOT deleted in this task — `WorkspaceMemberResource` and `WorkspaceInvitationResource` still render the `role` relation with it until Task 2. It is deleted in Task 2 Step 11.

- [ ] **Step 1: Remove role/permission routes**

In `Modules/UserManagement/routes/api.php` delete these lines (and the now-unused imports `PermissionController`, `RoleController`):

```php
        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
        Route::get('roles/{role}', [RoleController::class, 'show'])->name('roles.show');
        Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::patch('roles/{role}', [RoleController::class, 'update']);
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

        Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');
```

- [ ] **Step 2: Delete role CRUD files**

```bash
git rm Modules/UserManagement/app/Http/Controllers/RoleController.php \
       Modules/UserManagement/app/Http/Controllers/PermissionController.php \
       Modules/UserManagement/app/Services/RoleService.php \
       Modules/UserManagement/app/Repositories/RoleRepository.php \
       Modules/UserManagement/app/Http/Requests/StoreRoleRequest.php \
       Modules/UserManagement/app/Http/Requests/UpdateRoleRequest.php \
       Modules/UserManagement/app/Http/Requests/FilterRoleRequest.php \
       Modules/UserManagement/app/Http/Requests/DeleteRoleRequest.php \
       Modules/UserManagement/app/Support/PermissionRegistry.php \
       tests/Feature/RoleCrudTest.php
```

- [ ] **Step 3: Remove `existsForRole` from WorkspaceMemberRepository**

Delete this method from `Modules/UserManagement/app/Repositories/WorkspaceMemberRepository.php` (its only caller was `DeleteRoleRequest`):

```php
    public function existsForRole(int $roleId): bool
    {
        return $this->workspaceMember
            ->filter(['role_id' => $roleId])
            ->exists();
    }
```

- [ ] **Step 4: Update VerifiedEmailMiddlewareTest dataset**

In `tests/Feature/VerifiedEmailMiddlewareTest.php` remove the two deleted routes from the dataset:

```php
])->with([
    ['GET', '/api/v1/projects'],
    ['GET', '/api/v1/members'],
    ['GET', '/api/v1/activity-logs'],
]);
```

- [ ] **Step 5: Remove the role-CRUD test from WorkspaceMembersTest**

In `tests/Feature/WorkspaceMembersTest.php` delete the whole `it('creates a workspace role with selected permissions', ...)` block (lines 35–47).

- [ ] **Step 6: Run affected tests**

Run: `docker compose exec api php artisan test --compact --filter="VerifiedEmailMiddlewareTest|WorkspaceMembersTest"`
Expected: PASS (role CRUD tests gone; member/invitation tests still use the spatie `Role` model, which still exists).

- [ ] **Step 7: Pint + commit**

```bash
docker compose exec api vendor/bin/pint --dirty --format agent
git add -A
git commit -m "refactor: remove role CRUD and permission endpoints"
```

---

### Task 2: Swap schema and code to fixed `role` string

The atomic core: rewrite migrations (dev-only, destructive — approved), move every reference from `role_id`/`is_owner` to `role`, rename `WorkspaceOwnerRequest` → `WorkspaceAdminRequest` (superadmin+admin pass). Fine-grained hierarchy guards land in Task 4.

**Files:**
- Modify: `database/migrations/2026_06_29_000001_create_workspace_members_table.php`
- Modify: `database/migrations/2026_06_29_000002_create_workspace_invitations_table.php`
- Modify: `Modules/UserManagement/app/Models/WorkspaceMember.php`
- Modify: `Modules/UserManagement/app/Models/WorkspaceInvitation.php`
- Modify: `app/Models/User.php` (pivot)
- Modify: `Modules/UserManagement/app/Models/Workspace.php` (pivot)
- Modify: `Modules/UserManagement/app/Services/WorkspaceService.php`
- Modify: `Modules/UserManagement/app/Services/WorkspaceInvitationService.php`
- Modify: `Modules/UserManagement/app/Services/WorkspaceMemberService.php`
- Modify: `Modules/UserManagement/app/Repositories/WorkspaceMemberRepository.php`
- Modify: `Modules/UserManagement/app/Repositories/WorkspaceInvitationRepository.php` (eager loads)
- Rename: `Modules/UserManagement/app/Http/Requests/WorkspaceOwnerRequest.php` → `WorkspaceAdminRequest.php`
- Modify: `Modules/UserManagement/app/Http/Requests/InviteWorkspaceMemberRequest.php`
- Modify: `Modules/UserManagement/app/Http/Requests/UpdateWorkspaceMemberRoleRequest.php`
- Modify: `Modules/UserManagement/app/Http/Requests/DeleteWorkspaceMemberRequest.php`
- Modify: `Modules/UserManagement/app/Http/Requests/FilterWorkspaceMemberRequest.php`
- Modify: `Modules/UserManagement/app/Http/Resources/WorkspaceMemberResource.php`
- Modify: `Modules/UserManagement/app/Http/Resources/WorkspaceInvitationResource.php`
- Delete: `Modules/UserManagement/app/Http/Resources/RoleResource.php`
- Modify: `tests/Feature/WorkspaceMembersTest.php`, `tests/Feature/ProjectCrudTest.php`, `tests/Feature/ProjectModesTest.php`, `tests/Feature/FormUpsertTest.php`, `tests/Feature/ActiveWorkspaceTest.php`

**Interfaces:**
- Consumes: Task 1's repository (no `existsForRole`).
- Produces (used by Task 4):
  - `WorkspaceMember::ROLE_SUPERADMIN|ROLE_ADMIN|ROLE_MEMBER` (strings `'superadmin'|'admin'|'member'`), `WorkspaceMember::ROLES`, `MANAGER_ROLES`, `ASSIGNABLE_ROLES` (const arrays)
  - `WorkspaceMember->isSuperadmin(): bool`, `WorkspaceMember->canManageMembers(): bool`
  - `WorkspaceMemberRepository->roleFor(int $workspaceId, int $userId): ?string`
  - `WorkspaceMemberRepository->superadminCount(int $workspaceId): int`
  - `WorkspaceAdminRequest` base FormRequest with `protected function workspaceId(): ?int`

- [ ] **Step 1: Update failing tests first — rewrite test helpers/assertions to the target API**

`tests/Feature/WorkspaceMembersTest.php` — full replacement content:

```php
<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Modules\UserManagement\Events\WorkspaceInvitationCreated;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceInvitation;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

function actingWorkspaceSuperadmin(): array
{
    app(ClientRepository::class)->createPersonalAccessGrantClient('Test Personal Access Client', 'users');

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

function addWorkspaceMember(Workspace $workspace, string $role = WorkspaceMember::ROLE_MEMBER): User
{
    $member = User::factory()->create();

    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $member->id,
        'role' => $role,
    ]);

    return $member;
}

it('invites a new member with the admin role', function () {
    [$owner, $workspace] = actingWorkspaceSuperadmin();
    Event::fake([WorkspaceInvitationCreated::class]);

    $response = $this->postJson('/api/v1/members/invite', [
        'email' => 'invitee@example.com',
        'role' => WorkspaceMember::ROLE_ADMIN,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.email', 'invitee@example.com')
        ->assertJsonPath('data.role', WorkspaceMember::ROLE_ADMIN);

    $this->assertDatabaseHas('workspace_invitations', [
        'workspace_id' => $workspace->id,
        'email' => 'invitee@example.com',
        'role' => WorkspaceMember::ROLE_ADMIN,
        'invited_by' => $owner->id,
        'accepted_at' => null,
    ]);

    Event::assertDispatched(WorkspaceInvitationCreated::class);
});

it('registers a new user through an invitation token', function () {
    [, $workspace] = actingWorkspaceSuperadmin();
    Event::fake([WorkspaceInvitationCreated::class]);

    $this->postJson('/api/v1/members/invite', [
        'email' => 'new-user@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])->assertCreated();

    $plainToken = null;

    Event::assertDispatched(WorkspaceInvitationCreated::class, function (WorkspaceInvitationCreated $event) use (&$plainToken) {
        $query = parse_url($event->invitationUrl, PHP_URL_QUERY);
        parse_str((string) $query, $parameters);
        $plainToken = $parameters['token'] ?? null;

        return is_string($plainToken);
    });

    $response = $this->postJson('/api/v1/members/invitations/register', [
        'token' => $plainToken,
        'name' => 'New User',
        'password' => 'Password1',
        'password_confirmation' => 'Password1',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.email', 'new-user@example.com');

    $createdUser = User::where('email', 'new-user@example.com')->firstOrFail();

    $this->assertDatabaseHas('workspace_members', [
        'workspace_id' => $workspace->id,
        'user_id' => $createdUser->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
    ]);

    $this->assertDatabaseMissing('workspace_invitations', [
        'workspace_id' => $workspace->id,
        'email' => 'new-user@example.com',
        'accepted_at' => null,
    ]);
});

it('prevents removing the last workspace superadmin', function () {
    [$owner] = actingWorkspaceSuperadmin();

    $this->deleteJson("/api/v1/members/{$owner->id}")
        ->assertUnprocessable();
});

it('forbids members from inviting', function () {
    [, $workspace] = actingWorkspaceSuperadmin();

    $member = addWorkspaceMember($workspace);
    test()->actingAs($member, 'api');

    $this->postJson('/api/v1/members/invite', [
        'email' => 'someone@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])->assertForbidden();
});

it('rejects inviting an email that belongs to an existing user', function () {
    [$owner] = actingWorkspaceSuperadmin();

    $this->postJson('/api/v1/members/invite', [
        'email' => $owner->email,
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('rejects inviting an email that already has a pending invitation', function () {
    actingWorkspaceSuperadmin();
    Event::fake([WorkspaceInvitationCreated::class]);

    $this->postJson('/api/v1/members/invite', [
        'email' => 'pending@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])->assertCreated();

    $this->postJson('/api/v1/members/invite', [
        'email' => 'pending@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('rejects inviting with the superadmin role', function () {
    actingWorkspaceSuperadmin();

    $this->postJson('/api/v1/members/invite', [
        'email' => 'someone@example.com',
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');
});

it('rejects an expired invitation token', function () {
    [$owner, $workspace] = actingWorkspaceSuperadmin();

    $plainToken = Str::random(64);

    WorkspaceInvitation::create([
        'workspace_id' => $workspace->id,
        'email' => 'expired@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
        'invited_by' => $owner->id,
        'token' => hash('sha256', $plainToken),
        'expires_at' => now()->subDay(),
    ]);

    $this->getJson("/api/v1/members/invitations/{$plainToken}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('token');
});

it('rejects an already accepted invitation token', function () {
    [$owner, $workspace] = actingWorkspaceSuperadmin();

    $plainToken = Str::random(64);

    $invitation = WorkspaceInvitation::create([
        'workspace_id' => $workspace->id,
        'email' => 'accepted@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
        'invited_by' => $owner->id,
        'token' => hash('sha256', $plainToken),
        'expires_at' => now()->addDay(),
    ]);
    $invitation->forceFill(['accepted_at' => now()])->save();

    $this->postJson('/api/v1/members/invitations/register', [
        'token' => $plainToken,
        'name' => 'Late User',
        'password' => 'Password1',
        'password_confirmation' => 'Password1',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('token');
});
```

Notes vs the old file: helper renamed (`actingWorkspaceOwner` → `actingWorkspaceSuperadmin`), the "rejects a role belonging to another workspace" test is deleted (no roles table), replaced by "rejects inviting with the superadmin role".

In `tests/Feature/ProjectCrudTest.php`, `tests/Feature/ProjectModesTest.php`, `tests/Feature/FormUpsertTest.php`: replace

```php
        'role_id' => null,
        'is_owner' => true,
```

with

```php
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
```

(each of these files already imports `Modules\UserManagement\Models\WorkspaceMember`).

In `tests/Feature/ActiveWorkspaceTest.php` replace both member-creation lines:

```php
        ['workspace_id' => $first->id, 'user_id' => $user->id, 'role' => WorkspaceMember::ROLE_SUPERADMIN],
        ['workspace_id' => $second->id, 'user_id' => $user->id, 'role' => WorkspaceMember::ROLE_SUPERADMIN],
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `docker compose exec api php artisan test --compact --filter=WorkspaceMembersTest`
Expected: FAIL (`role` column does not exist / class constants undefined).

- [ ] **Step 3: Rewrite the two migrations**

`database/migrations/2026_06_29_000001_create_workspace_members_table.php` — `up()` becomes:

```php
    public function up(): void
    {
        Schema::create('workspace_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role')->default('member');
            $table->timestamps();

            $table->unique(['workspace_id', 'user_id']);
            $table->index('workspace_id');
            $table->index('user_id');
            $table->index('role');
        });
    }
```

`database/migrations/2026_06_29_000002_create_workspace_invitations_table.php` — `up()` becomes:

```php
    public function up(): void
    {
        Schema::create('workspace_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('email');
            $table->string('role');
            $table->foreignId('invited_by')->constrained('users')->cascadeOnDelete();
            $table->string('token')->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'email', 'accepted_at']);
            $table->index('workspace_id');
            $table->index('email');
            $table->index('role');
            $table->index('invited_by');
        });
    }
```

- [ ] **Step 4: Rewrite WorkspaceMember model**

`Modules/UserManagement/app/Models/WorkspaceMember.php` — full replacement:

```php
<?php

namespace Modules\UserManagement\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceMember extends Model
{
    use BelongsToWorkspace;

    public const ROLE_SUPERADMIN = 'superadmin';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_MEMBER = 'member';

    public const ROLES = [self::ROLE_SUPERADMIN, self::ROLE_ADMIN, self::ROLE_MEMBER];

    public const MANAGER_ROLES = [self::ROLE_SUPERADMIN, self::ROLE_ADMIN];

    public const ASSIGNABLE_ROLES = [self::ROLE_ADMIN, self::ROLE_MEMBER];

    protected $fillable = [
        'workspace_id',
        'user_id',
        'role',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isSuperadmin(): bool
    {
        return $this->role === self::ROLE_SUPERADMIN;
    }

    public function canManageMembers(): bool
    {
        return in_array($this->role, self::MANAGER_ROLES, true);
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        if (isset($filters['workspace_id'])) {
            $query->where('workspace_id', $filters['workspace_id']);
        }

        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (isset($filters['email'])) {
            $query->whereHas('user', fn (Builder $userQuery) => $userQuery->where('email', 'like', '%'.$filters['email'].'%'));
        }

        if (isset($filters['role'])) {
            $query->where('role', $filters['role']);
        }

        return $query;
    }
}
```

- [ ] **Step 5: Update WorkspaceInvitation model**

In `Modules/UserManagement/app/Models/WorkspaceInvitation.php`:
- In `$fillable`: replace `'role_id'` with `'role'`.
- Delete the `role(): BelongsTo` relation method.
- In `scopeFilter`: replace the `role_id` block with:

```php
        if (isset($filters['role'])) {
            $query->where('role', $filters['role']);
        }
```

- [ ] **Step 6: Update pivots on User and Workspace**

`app/Models/User.php` line 41 and `Modules/UserManagement/app/Models/Workspace.php` line 33 — both:

```php
            ->withPivot(['role'])
```

- [ ] **Step 7: Update repositories**

`Modules/UserManagement/app/Repositories/WorkspaceMemberRepository.php`:
- `filter()`: `->with(['user', 'role'])` → `->with('user')`
- `update()`: `->load(['user', 'role'])` → `->load('user')`
- Replace `ownerCount()` and `isOwner()` with:

```php
    public function superadminCount(int $workspaceId): int
    {
        return $this->workspaceMember
            ->withoutGlobalScopes()
            ->filter([
                'workspace_id' => $workspaceId,
                'role' => WorkspaceMember::ROLE_SUPERADMIN,
            ])
            ->count();
    }

    public function roleFor(int $workspaceId, int $userId): ?string
    {
        return $this->workspaceMember
            ->withoutGlobalScopes()
            ->filter([
                'workspace_id' => $workspaceId,
                'user_id' => $userId,
            ])
            ->value('role');
    }
```

`Modules/UserManagement/app/Repositories/WorkspaceInvitationRepository.php`:
- `->with(['workspace', 'role'])` → `->with('workspace')` (line 20)
- `->load(['workspace', 'role'])` → `->load('workspace')` (line 43)

- [ ] **Step 8: Update services**

`Modules/UserManagement/app/Services/WorkspaceService.php` — member creation in `createForOwner()`:

```php
        $this->workspaceMemberRepository->create([
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'role' => WorkspaceMember::ROLE_SUPERADMIN,
        ]);
```

(add import `use Modules\UserManagement\Models\WorkspaceMember;`)

`Modules/UserManagement/app/Services/WorkspaceInvitationService.php`:
- `invite()`: `'role_id' => $data['role_id'],` → `'role' => $data['role'],` and `->load(['workspace', 'role'])` → `->load('workspace')`
- `register()` member creation:

```php
            $this->workspaceMemberRepository->create([
                'workspace_id' => $invitation->workspace_id,
                'user_id' => $user->id,
                'role' => $invitation->role,
            ]);
```

`Modules/UserManagement/app/Services/WorkspaceMemberService.php` — `updateRole()`:

```php
        return $this->workspaceMemberRepository->update($member, [
            'role' => $data['role'],
        ]);
```

- [ ] **Step 9: Rename WorkspaceOwnerRequest → WorkspaceAdminRequest**

```bash
git mv Modules/UserManagement/app/Http/Requests/WorkspaceOwnerRequest.php Modules/UserManagement/app/Http/Requests/WorkspaceAdminRequest.php
```

Full replacement content:

```php
<?php

namespace Modules\UserManagement\Http\Requests;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Context;
use Modules\UserManagement\Models\WorkspaceMember;
use Modules\UserManagement\Repositories\WorkspaceMemberRepository;

class WorkspaceAdminRequest extends FormRequest
{
    public function authorize(WorkspaceMemberRepository $workspaceMemberRepository): bool
    {
        $workspaceId = $this->workspaceId();

        if ($workspaceId === null) {
            return false;
        }

        $role = $workspaceMemberRepository->roleFor($workspaceId, $this->user()->id);

        return in_array($role, WorkspaceMember::MANAGER_ROLES, true);
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [];
    }

    protected function workspaceId(): ?int
    {
        return Context::getHidden('active_workspace_id');
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Only workspace admins can perform this action.');
    }
}
```

- [ ] **Step 10: Update member FormRequests**

`Modules/UserManagement/app/Http/Requests/InviteWorkspaceMemberRequest.php`:
- `extends WorkspaceOwnerRequest` → `extends WorkspaceAdminRequest`
- Replace the `role_id` rule with (import `Modules\UserManagement\Models\WorkspaceMember`):

```php
            'role' => ['required', 'string', Rule::in(WorkspaceMember::ASSIGNABLE_ROLES)],
```

`Modules/UserManagement/app/Http/Requests/UpdateWorkspaceMemberRoleRequest.php` — full replacement:

```php
<?php

namespace Modules\UserManagement\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Modules\UserManagement\Models\WorkspaceMember;

class UpdateWorkspaceMemberRoleRequest extends WorkspaceAdminRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::in(WorkspaceMember::ROLES)],
        ];
    }
}
```

`Modules/UserManagement/app/Http/Requests/DeleteWorkspaceMemberRequest.php`:
- `extends WorkspaceOwnerRequest` → `extends WorkspaceAdminRequest`
- Replace the guard body in `after()`:

```php
                if ($member->isSuperadmin() && $workspaceMemberRepository->superadminCount($member->workspace_id) <= 1) {
                    $validator->errors()->add('user', 'The last workspace superadmin cannot be removed.');
                }
```

`Modules/UserManagement/app/Http/Requests/FilterWorkspaceMemberRequest.php` — replace the `role_id` rule (import `Illuminate\Validation\Rule` and `Modules\UserManagement\Models\WorkspaceMember`):

```php
            'role' => ['nullable', 'string', Rule::in(WorkspaceMember::ROLES)],
```

- [ ] **Step 11: Update resources, delete RoleResource**

`Modules/UserManagement/app/Http/Resources/WorkspaceMemberResource.php` `toArray()`:

```php
        return [
            'id' => $this->id,
            'user' => new UserResource($this->whenLoaded('user')),
            'role' => $this->role,
            'created_at' => $this->created_at,
        ];
```

`Modules/UserManagement/app/Http/Resources/WorkspaceInvitationResource.php` `toArray()`:

```php
        return [
            'id' => $this->id,
            'email' => $this->email,
            'workspace' => new WorkspaceResource($this->whenLoaded('workspace')),
            'role' => $this->role,
            'expires_at' => $this->expires_at,
            'accepted_at' => $this->accepted_at,
        ];
```

```bash
git rm Modules/UserManagement/app/Http/Resources/RoleResource.php
```

- [ ] **Step 12: Grep for leftovers**

Run: `grep -rn "role_id\|is_owner\|WorkspaceOwnerRequest" app Modules tests database/migrations --include="*.php"`
Expected: the only matches are inside `database/migrations/2026_06_28_222657_create_permission_tables.php` (spatie's own pivot columns — deleted in Task 3). Fix any other stragglers.

- [ ] **Step 13: Run the full suite**

Run: `docker compose exec api php artisan test --compact`
Expected: PASS. (RefreshDatabase rebuilds schema from the rewritten migrations; the spatie permission migration still runs harmlessly until Task 3.)

- [ ] **Step 14: Refresh the dev database**

Run: `docker compose exec api php artisan migrate:fresh`
Expected: all migrations run cleanly. (Destructive on dev data — approved in spec.)

- [ ] **Step 15: Pint + commit**

```bash
docker compose exec api vendor/bin/pint --dirty --format agent
git add -A
git commit -m "refactor: replace role_id/is_owner with fixed role string on members and invitations"
```

---

### Task 3: Remove spatie/laravel-permission

**Files:**
- Delete: `Modules/UserManagement/app/Models/Role.php`
- Delete: `config/permission.php`
- Delete: `database/migrations/2026_06_28_222657_create_permission_tables.php`
- Modify: `app/Http/Middleware/ResolveActiveWorkspace.php`
- Modify: `composer.json` / `composer.lock` (via composer)

**Interfaces:**
- Consumes: Task 2 (nothing references the `Role` model or spatie APIs anymore).
- Produces: spatie-free dependency tree; `ResolveActiveWorkspace` without `PermissionRegistrar`.

- [ ] **Step 1: Verify nothing references spatie/Role**

Run: `grep -rni "spatie\|Models\\\\Role\|PermissionRegistrar" app Modules tests --include="*.php"`
Expected: only `app/Http/Middleware/ResolveActiveWorkspace.php` and `Modules/UserManagement/app/Models/Role.php` match.

- [ ] **Step 2: Update ResolveActiveWorkspace**

In `app/Http/Middleware/ResolveActiveWorkspace.php` delete:

```php
use Spatie\Permission\PermissionRegistrar;
```

and

```php
        app(PermissionRegistrar::class)->setPermissionsTeamId($workspaceId);
```

- [ ] **Step 3: Delete Role model, permission config, permission migration**

```bash
git rm Modules/UserManagement/app/Models/Role.php config/permission.php database/migrations/2026_06_28_222657_create_permission_tables.php
```

- [ ] **Step 4: Remove the composer dependency**

Run: `docker compose exec api composer remove spatie/laravel-permission`
Expected: package removed, autoload regenerated without errors.

- [ ] **Step 5: Run the full suite**

Run: `docker compose exec api php artisan test --compact`
Expected: PASS.

- [ ] **Step 6: Refresh dev database (drops orphaned permission tables)**

Run: `docker compose exec api php artisan migrate:fresh`
Expected: clean run; no `roles`/`permissions` tables created.

- [ ] **Step 7: Pint + commit**

```bash
docker compose exec api vendor/bin/pint --dirty --format agent
git add -A
git commit -m "refactor: remove spatie/laravel-permission package"
```

---

### Task 4: Role-hierarchy guards

Admin cannot assign superadmin, cannot modify/remove a superadmin; last superadmin cannot be demoted. TDD: tests first.

**Files:**
- Create: `tests/Feature/WorkspaceRoleGuardsTest.php`
- Modify: `Modules/UserManagement/app/Http/Requests/UpdateWorkspaceMemberRoleRequest.php`
- Modify: `Modules/UserManagement/app/Http/Requests/DeleteWorkspaceMemberRequest.php`

**Interfaces:**
- Consumes: `WorkspaceMember::ROLE_*` constants, `isSuperadmin()`, `WorkspaceMemberRepository->roleFor()`, `->superadminCount()`, `->findByUser()`, `WorkspaceAdminRequest->workspaceId()` (all from Task 2).
- Produces: final authorization behavior; nothing downstream.

- [ ] **Step 1: Write the failing tests**

`tests/Feature/WorkspaceRoleGuardsTest.php`:

```php
<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\ClientRepository;
use Modules\UserManagement\Models\Workspace;
use Modules\UserManagement\Models\WorkspaceMember;

uses(RefreshDatabase::class);

function guardTestWorkspace(): array
{
    app(ClientRepository::class)->createPersonalAccessGrantClient('Test Personal Access Client', 'users');

    $superadmin = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_id' => $superadmin->id]);

    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $superadmin->id,
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ]);

    return [$superadmin, $workspace];
}

function guardTestMember(Workspace $workspace, string $role): User
{
    $user = User::factory()->create();

    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => $role,
    ]);

    return $user;
}

function actAsInWorkspace(User $user, Workspace $workspace): void
{
    test()->actingAs($user, 'api')->withHeader('X-Workspace-Slug', $workspace->slug);
}

it('lets an admin invite a member', function () {
    [, $workspace] = guardTestWorkspace();
    $admin = guardTestMember($workspace, WorkspaceMember::ROLE_ADMIN);
    actAsInWorkspace($admin, $workspace);

    Illuminate\Support\Facades\Event::fake([Modules\UserManagement\Events\WorkspaceInvitationCreated::class]);

    $this->postJson('/api/v1/members/invite', [
        'email' => 'newbie@example.com',
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])->assertCreated();
});

it('lets a superadmin promote a member to superadmin', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    $member = guardTestMember($workspace, WorkspaceMember::ROLE_MEMBER);
    actAsInWorkspace($superadmin, $workspace);

    $this->patchJson("/api/v1/members/{$member->id}/role", [
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ])->assertOk()
        ->assertJsonPath('data.role', WorkspaceMember::ROLE_SUPERADMIN);
});

it('forbids an admin from granting the superadmin role', function () {
    [, $workspace] = guardTestWorkspace();
    $admin = guardTestMember($workspace, WorkspaceMember::ROLE_ADMIN);
    $member = guardTestMember($workspace, WorkspaceMember::ROLE_MEMBER);
    actAsInWorkspace($admin, $workspace);

    $this->patchJson("/api/v1/members/{$member->id}/role", [
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');
});

it('forbids an admin from changing a superadmin role', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    $admin = guardTestMember($workspace, WorkspaceMember::ROLE_ADMIN);
    actAsInWorkspace($admin, $workspace);

    $this->patchJson("/api/v1/members/{$superadmin->id}/role", [
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user');
});

it('forbids an admin from removing a superadmin', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    guardTestMember($workspace, WorkspaceMember::ROLE_SUPERADMIN);
    $admin = guardTestMember($workspace, WorkspaceMember::ROLE_ADMIN);
    actAsInWorkspace($admin, $workspace);

    $this->deleteJson("/api/v1/members/{$superadmin->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user');
});

it('lets a superadmin remove another superadmin when one remains', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    $other = guardTestMember($workspace, WorkspaceMember::ROLE_SUPERADMIN);
    actAsInWorkspace($superadmin, $workspace);

    $this->deleteJson("/api/v1/members/{$other->id}")->assertOk();
});

it('prevents demoting the last superadmin', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    actAsInWorkspace($superadmin, $workspace);

    $this->patchJson("/api/v1/members/{$superadmin->id}/role", [
        'role' => WorkspaceMember::ROLE_ADMIN,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user');
});

it('forbids a member from changing roles', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    $member = guardTestMember($workspace, WorkspaceMember::ROLE_MEMBER);
    actAsInWorkspace($member, $workspace);

    $this->patchJson("/api/v1/members/{$superadmin->id}/role", [
        'role' => WorkspaceMember::ROLE_MEMBER,
    ])->assertForbidden();
});

it('forbids a member from removing members', function () {
    [$superadmin, $workspace] = guardTestWorkspace();
    $member = guardTestMember($workspace, WorkspaceMember::ROLE_MEMBER);
    actAsInWorkspace($member, $workspace);

    $this->deleteJson("/api/v1/members/{$superadmin->id}")->assertForbidden();
});

it('makes the workspace creator a superadmin on registration', function () {
    app(ClientRepository::class)->createPersonalAccessGrantClient('Test Personal Access Client', 'users');

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Creator',
        'email' => 'creator@example.com',
        'password' => 'Password1',
        'password_confirmation' => 'Password1',
    ])->assertCreated();

    $user = User::where('email', 'creator@example.com')->firstOrFail();

    $this->assertDatabaseHas('workspace_members', [
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_SUPERADMIN,
    ]);
});
```

Note for the implementer: before writing, check `tests/Feature/PasswordResetFlowTest.php` or `AuthController` for the actual register endpoint payload/response codes and adjust the last test to match existing register-flow tests (status may be 200 or 201; field names may differ).

- [ ] **Step 2: Run tests to verify the guard tests fail**

Run: `docker compose exec api php artisan test --compact --filter=WorkspaceRoleGuardsTest`
Expected: the four guard tests (admin-grants-superadmin, admin-changes-superadmin, admin-removes-superadmin, demote-last-superadmin) FAIL; the others may already pass.

- [ ] **Step 3: Add guards to UpdateWorkspaceMemberRoleRequest**

Full replacement of `Modules/UserManagement/app/Http/Requests/UpdateWorkspaceMemberRoleRequest.php`:

```php
<?php

namespace Modules\UserManagement\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\UserManagement\Models\WorkspaceMember;
use Modules\UserManagement\Repositories\WorkspaceMemberRepository;

class UpdateWorkspaceMemberRoleRequest extends WorkspaceAdminRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::in(WorkspaceMember::ROLES)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(WorkspaceMemberRepository $workspaceMemberRepository): array
    {
        return [
            function (Validator $validator) use ($workspaceMemberRepository): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                try {
                    $member = $workspaceMemberRepository->findByUser((int) $this->route('user'));
                } catch (ModelNotFoundException) {
                    return;
                }

                $actingRole = $workspaceMemberRepository->roleFor((int) $this->workspaceId(), $this->user()->id);
                $requestedRole = $this->input('role');
                $actingIsSuperadmin = $actingRole === WorkspaceMember::ROLE_SUPERADMIN;

                if (! $actingIsSuperadmin && $requestedRole === WorkspaceMember::ROLE_SUPERADMIN) {
                    $validator->errors()->add('role', 'Only a superadmin can grant the superadmin role.');
                }

                if (! $actingIsSuperadmin && $member->isSuperadmin()) {
                    $validator->errors()->add('user', 'Only a superadmin can change the role of a superadmin.');
                }

                if ($member->isSuperadmin()
                    && $requestedRole !== WorkspaceMember::ROLE_SUPERADMIN
                    && $workspaceMemberRepository->superadminCount($member->workspace_id) <= 1) {
                    $validator->errors()->add('user', 'The last workspace superadmin cannot be demoted.');
                }
            },
        ];
    }
}
```

- [ ] **Step 4: Add acting-role guard to DeleteWorkspaceMemberRequest**

Full replacement of `Modules/UserManagement/app/Http/Requests/DeleteWorkspaceMemberRequest.php`:

```php
<?php

namespace Modules\UserManagement\Http\Requests;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\Validator;
use Modules\UserManagement\Models\WorkspaceMember;
use Modules\UserManagement\Repositories\WorkspaceMemberRepository;

class DeleteWorkspaceMemberRequest extends WorkspaceAdminRequest
{
    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(WorkspaceMemberRepository $workspaceMemberRepository): array
    {
        return [
            function (Validator $validator) use ($workspaceMemberRepository): void {
                try {
                    $member = $workspaceMemberRepository->findByUser((int) $this->route('user'));
                } catch (ModelNotFoundException) {
                    return;
                }

                if (! $member->isSuperadmin()) {
                    return;
                }

                $actingRole = $workspaceMemberRepository->roleFor((int) $this->workspaceId(), $this->user()->id);

                if ($actingRole !== WorkspaceMember::ROLE_SUPERADMIN) {
                    $validator->errors()->add('user', 'Only a superadmin can remove a superadmin.');
                }

                if ($workspaceMemberRepository->superadminCount($member->workspace_id) <= 1) {
                    $validator->errors()->add('user', 'The last workspace superadmin cannot be removed.');
                }
            },
        ];
    }
}
```

- [ ] **Step 5: Run the guard tests**

Run: `docker compose exec api php artisan test --compact --filter=WorkspaceRoleGuardsTest`
Expected: PASS.

- [ ] **Step 6: Run the full suite**

Run: `docker compose exec api php artisan test --compact`
Expected: PASS.

- [ ] **Step 7: Pint + commit**

```bash
docker compose exec api vendor/bin/pint --dirty --format agent
git add -A
git commit -m "feat: enforce role hierarchy guards for member management"
```
