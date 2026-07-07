# Codebase Review — Enhancement Notes

Scan date: 2026-07-07. Covers `Modules/UserManagement`, `Modules/ProjectManagment`, `Modules/ActivityLog`, and cross-cutting `app/` + infrastructure code.

---

## HIGH — fix first

### 1. No "active workspace" concept — three components pick different workspaces
- `app/Models/Scopes/WorkspaceScope.php:20` filters reads by **all** of the user's workspaces (`whereIn` all ids).
- `app/Models/Concerns/BelongsToWorkspace.php:55` and `app/Http/Middleware/SetPermissionsTeamId.php:18` pick the user's **first** workspace (`->value('workspaces.id')`).
- `Modules/UserManagement/app/Http/Requests/WorkspaceOwnerRequest.php:32` does the same.

A user in 2+ workspaces reads cross-workspace data while writes, permission team, and owner checks land on one arbitrary workspace.
**Enhancement:** introduce an explicit current-workspace resolver (request header or token claim) and use it consistently in the scope, the `creating` hook, the permissions middleware, and authorization requests.

### 2. `BelongsToWorkspace` `updating` hook silently reassigns `workspace_id`
`app/Models/Concerns/BelongsToWorkspace.php:33-39` — every update forces `workspace_id` to the actor's first workspace, so editing a record belonging to another workspace moves it there. Cross-tenant data corruption path.
**Enhancement:** set `workspace_id` only on `creating`; workspace ownership should be immutable on update.

### 3. Cross-tenant leak in ActivityLog listing
`Modules/ActivityLog/app/Http/Controllers/ActivityLogController.php:19` — `$request->user()->workspace_id` is always `null` (workspaces are many-to-many, no such column), so the `isset()` check in the filter skips workspace scoping and returns **every** workspace's logs.
**Enhancement:** resolve the active workspace id properly, and add `BelongsToWorkspace` to `ActivityLog` (`Modules/ActivityLog/app/Models/ActivityLog.php:9`) so the global scope catches this class of bug.

### 4. Defined permissions are never enforced
`Modules/UserManagement/app/Support/PermissionRegistry.php` defines granular permissions (`workspace.manage_members`, `manage_roles`, `invite_members`, …) assignable to roles, but every mutating endpoint is gated only by `WorkspaceOwnerRequest` (owner-or-nothing). Non-owner members can never use granted permissions; ProjectManagment endpoints have **no** role/permission checks at all (all `authorize()` return `true`, no policies).
**Enhancement:** replace blanket owner checks with permission-based Gates/Policies (`$user->can('workspace.manage_roles')`), and add membership/role checks to ProjectManagment FormRequests.

### 5. User enumeration in password-reset flow
`Modules/UserManagement/app/Http/Requests/ForgotPasswordRequest.php:17` and `ResetPasswordRequest.php:18` use `exists:users,email`, returning 422 for unknown emails — defeats the controller's anti-enumeration design.
**Enhancement:** drop the `exists` rule; always return a generic "code sent" response.

### 6. No global API rate limiting
`bootstrap/app.php:16-20` — the `api` group has no `throttle` middleware; only OTP has its own limiter. Login, register, and all module endpoints are unthrottled.
**Enhancement:** append `throttle:api` in `withMiddleware` and define the limiter in a provider. Also add per-route throttles (e.g. `throttle:5,1`) on email verify/resend and public invitation routes (`Modules/UserManagement/routes/api.php:46-59`).

### 7. Repositories use forbidden `->newQuery()`
- `Modules/UserManagement/app/Repositories/OtpRepository.php:14,19,29,48,58`
- `Modules/UserManagement/app/Repositories/UserRepository.php:13,16,23`
- `Modules/ProjectManagment/app/Repositories/ProjectRepository.php:14,20,25`
- `Modules/ActivityLog/app/Repositories/ActivityLogRepository.php:14,19`

Convention explicitly forbids this.
**Enhancement:** call query methods directly on the injected model (`$this->otp->where(...)`).

---

## MEDIUM

### Security

8. **Login timing side-channel** — `Modules/UserManagement/app/Services/AuthService.php:75-79` only runs `Hash::check` when the user exists; timing distinguishes registered emails. Run a dummy `Hash::check` against a constant hash when the user is missing.
9. **Google OAuth stateless + unhandled exceptions** — `Modules/UserManagement/app/Services/GoogleAuthService.php:18,23` uses `->stateless()` (no CSRF state) and doesn't catch `InvalidStateException`/network errors → 500s. Validate a signed `state` and catch Socialite exceptions.
10. **Google auto-link account takeover vector** — `GoogleAuthService::resolveOrCreate()` (lines 28-42) links a Google identity to any email-matching account, including pre-existing **unverified** local accounts. Only auto-link when the local email is already verified. Also wrap resolve-or-create writes in one `DB::transaction` (currently `markEmailVerified`/`linkGoogle` run outside it).
11. **Passport tokens: default lifetimes, no scopes** — no `Passport::tokensExpireIn()`/`tokensCan()` anywhere; access + refresh tokens last ~1 year with full access. Set short-lived access tokens and define scopes in `AppServiceProvider::boot()`.
12. **CORS unconfigured** — no `config/cors.php`; defaults allow `*` despite an SPA at `FRONTEND_URL`. Publish and pin `allowed_origins`.
13. **DB runs as root with committed password** — `compose.yaml:67,72` (`MYSQL_ROOT_PASSWORD: password`, app connects as root). Create a least-privilege DB user; inject secrets.

### Correctness / dead code

14. **Board skeleton cache never written** — `Modules/ProjectManagment/app/Services/BoardService.php:20-25` only calls `Cache::forget`; nothing populates the key, yet `BoardCacheObserver` hooks 5 models and lazy-loads `->form->project_id` on every Field/FieldOption save. Implement `Cache::remember` in `kanban()` (and observe `Lead` too) or delete observer + `forgetSkeleton()`.
15. **Lead answer filter unreachable + wrong enum values** — `Modules/ProjectManagment/app/Services/LeadService.php:33-36` strips `answers` via `Arr::only(['due_from','due_to'])`, so the `answers` block in `Lead::scopeFilter` (`app/Models/Lead.php:52-64`) never runs; that scope also matches types `'price','options','checkout'` which don't exist in `FieldType`. Pass `answers` through and align with the enum via `Rule::enum`.
16. **GET endpoints create rows** — `Modules/ProjectManagment/app/Services/FieldService.php:23,30` — `index`/`show` call `firstOrCreateForProject()`, so reads can insert a `forms` row. Use read-only lookups on read paths.
17. **Activity logging has no producers** — `ActivityLogger::log()` is never called; `LogsActivity` trait only adds a relation. Nothing is ever recorded. Wire model observers/events to the (well-built) queued `RecordActivityLog` job.

### Performance / infra

18. **Static caches leak across requests** — `WorkspaceScope.php:12` and `BelongsToWorkspace.php:21` use process-lifetime `static` caches keyed by user id; under queue workers/Octane, membership changes go stale across jobs. Scope per-request or flush on `queue.looping`.
19. **N+1 in workspace members listing** — `UserResource.php:21` always serializes `workspaces`, but `WorkspaceMemberRepository::filter` (line 15) only eager-loads `['user','role']` → lazy load per member. Eager-load `user.workspaces` or use `whenLoaded('workspaces')`.
20. **Projects list unpaginated** — `Modules/ProjectManagment/app/Repositories/ProjectRepository.php:12-18` returns `->get()` unbounded. Paginate like the Lead list does.
21. **Per-row inserts in `replaceForField`** — `Modules/ProjectManagment/app/Repositories/FieldOptionRepository.php:55-66` loops `create()`; use one bulk `insert()` after delete (pattern already exists in `insertMany`).
22. **Missing index for answer filtering** — `lead_answers` only has `unique(lead_id, field_id)` + `index(workspace_id)`; the answers `whereHas` filters field-id-first. Add index on `field_id` (or `(field_id, value)`).
23. **Scheduler not running** — no scheduler container in `compose.yaml`; supervisor `scheduler` program is `autostart=false`. Any scheduled task (`passport:purge`, pruning) silently never runs. Add a `schedule:work` service.
24. **`Route::resource` leftover in web routes** — `Modules/UserManagement/routes/web.php:7` uses forbidden `Route::resource` against an empty stub controller. Delete the scaffolding.

---

## LOW

25. **OTP hardening** — `OtpService::verify()` (lines 55-57) leaves exhausted codes in place until next send (delete on max attempts); `ensureVerifiedWithinWindow()` (line 82) reuses `expire_minutes` as the reset window (add dedicated config). `config/otp.php` is orphaned — code reads `usermanagement.otp.*` and OTP length is hardcoded `random_int(100000, 999999)` ignoring config. Delete or wire it.
26. **Bulk field create skips single-title enforcement** — `FieldService::createMany()` (lines 35-77) inserts `is_title` as-is; the single-create path guards it (line 95). A project can end up with multiple title fields.
27. **Duplicate form lookups per lead write** — `LeadService.php:115,133` — `requireTitleField()` and `buildAnswers()` each resolve the form. Resolve once, pass down.
28. **Pending-invitation uniqueness not DB-enforced** — `workspace_invitations` unique `['workspace_id','email','accepted_at']` is ineffective for `NULL accepted_at` in MySQL. Add a generated-column/partial unique for pending rows.
29. **Workspace slug uses `uniqid`** — `WorkspaceService.php:25`; not collision-proof under concurrency, and `WorkspaceRepository::slugExists()` is dead code. Use a uniqueness loop or retry on constraint.
30. **No pruning** — `otps` and `workspace_invitations` grow forever. Add `Prunable` + `model:prune` schedule (requires #23).
31. **Stage name filter missing trailing wildcard** — `Modules/ProjectManagment/app/Models/Stage.php:32` — `'%'.$filters['name']` (no trailing `%`), inconsistent with all other models.
32. **Wasted eager load** — `ActivityLogRepository.php:21` loads `with('causer')` but `ActivityLogResource` only outputs `causer_id`. Drop the load or expose the causer.
33. **Inconsistent response envelope** — Auth controllers use `$this->ok()` (`{status, payload}`); Role/WorkspaceMember/Invitation/Permission controllers return raw `['data' => ...]`. Standardize on the base helper; also add an `error()` counterpart to `app/Http/Controllers/Controller.php`.
34. **Unnamed PATCH routes** — `Modules/ProjectManagment/routes/api.php:22,27,33,40,47,54` and `Modules/UserManagement/routes/api.php:71` — duplicate `patch` routes lack `->name()`. Use `Route::match(['put','patch'], ...)->name(...)`.
35. **Dead code / scaffolding** — `routes/web.php:5,9` (default welcome view, empty `/send-email` closure); stock `ExampleTest` stubs; unused `toBeOne`/`something()` in `tests/Pest.php`; dead 404 branch in `AuthService::resendEmailVerification` (line 67); unused imports in `FilterProjectRequest.php:6-7` and `FieldOptionRequest.php`.
36. **Tooling gaps** — no `larastan` (would have caught #3), no `pint.json`; `composer.json:26` pins unusual `laravel/pao` (verify vs `laravel/pail` on line 25). Enable global `uses(RefreshDatabase::class)->in('Feature')` in `tests/Pest.php:18` instead of per-file.
37. **Docker/env hygiene** — `entrypoint.sh` ignores the `RUN_MIGRATIONS` env and always runs `migrate --force` (races with >1 replica); `.env.example` missing `NIGHTWATCH_TOKEN` and `PASSPORT_PRIVATE_KEY`/`PASSPORT_PUBLIC_KEY`; dev bind-mounts + dev opcache layered over a production-baked image in `compose.yaml:11,15`.
38. **Missing test coverage** — no tests for the mail layer, `WorkspaceScope`/`BelongsToWorkspace` traits directly (would catch #1/#2), or `MakeModuleFeature`. Existing coverage (projects, roles, members, forms, leads, password reset, verified-email middleware) is good and uses factories properly.

---

## What's already solid

- Bulk inserts (`insertMany`/`upsert`) for fields, options, lead answers.
- `DB::transaction` around multi-step writes in Auth, Invitation, Role, Project, Lead, Field services.
- Constructor property-promotion DI throughout; explicit named verb routes (API); cursor pagination on leads.
- Mailables and listeners all `ShouldQueue` with `afterCommit`; queue worker container exists.
- No `$request->all()` anywhere — all controllers consume `->validated()`.
- API JSON exception rendering wired correctly; `team_foreign_key` set to `workspace_id` so Spatie roles scope properly.
