# Fixed Role System (superadmin / admin / member)

**Date:** 2026-07-10
**Status:** Approved

## Goal

Replace the spatie role-permission system (per-workspace role CRUD + permission registry) with three fixed workspace roles: `superadmin`, `admin`, `member`. No permissions table, no custom roles.

## Data Model

### workspace_members
- Drop `role_id` FK and `is_owner` boolean.
- Add `role` string column, default `member`, indexed.
- Role constants live on `WorkspaceMember`:
  - `ROLE_SUPERADMIN = 'superadmin'`
  - `ROLE_ADMIN = 'admin'`
  - `ROLE_MEMBER = 'member'`
  - `ROLES = [...]` (all three), `MANAGER_ROLES = [superadmin, admin]`, `ASSIGNABLE_ROLES = [admin, member]` (roles an invitation may carry)
- Helper methods: `isSuperadmin(): bool`, `canManageMembers(): bool` (role in MANAGER_ROLES).
- `scopeFilter` gains `role` filter, loses `role_id`/`is_owner` filters.

### workspace_invitations
- `role_id` FK becomes `role` string column.

### Migration strategy (dev only — destructive rewrite)
- Edit `2026_06_29_000001_create_workspace_members_table.php` and `2026_06_29_000002_create_workspace_invitations_table.php` in place.
- Delete `2026_06_28_222657_create_permission_tables.php`.
- Run `php artisan migrate:fresh` inside the container.

## Deletions

- Composer dependency `spatie/laravel-permission` + `config/permission.php`.
- `PermissionRegistrar` usage in `app/Http/Middleware/ResolveActiveWorkspace.php` (`setPermissionsTeamId` call and import).
- Module files: `Role` model, `RoleController`, `RoleService`, `RoleRepository`, `RoleResource`, `PermissionController`, `PermissionRegistry`, FormRequests `StoreRoleRequest`, `UpdateRoleRequest`, `FilterRoleRequest`, `DeleteRoleRequest`.
- Routes: all `roles/*` routes and `permissions` route in `Modules/UserManagement/routes/api.php`.
- Role CRUD tests.

## Authorization Rules

Enforced via FormRequest `authorize()` in the existing pattern. `WorkspaceOwnerRequest` is renamed to `WorkspaceAdminRequest` and passes when the acting member's role is in `MANAGER_ROLES`.

| Action | superadmin | admin | member |
|--------|-----------|-------|--------|
| View members | yes | yes | yes |
| Invite member (role: admin or member only) | yes | yes | no |
| Change a member's role to admin/member | yes | yes (not on a superadmin) | no |
| Grant/revoke superadmin | yes | no | no |
| Remove member | yes | yes (not a superadmin) | no |
| Content endpoints (projects/leads/forms/...) | yes | yes | yes |

Guards:
- Cannot demote or remove the **last superadmin** of a workspace (replaces the current last-owner guard in `DeleteWorkspaceMemberRequest`; same guard applies to role updates).
- An admin cannot modify or remove any member whose role is `superadmin`, and cannot assign the `superadmin` role.
- Invitations may only carry `admin` or `member`; superadmin is granted only by an existing superadmin via role update.

Content endpoints keep today's behavior: open to every workspace member, no new enforcement.

## Touch Points

- `WorkspaceService::create` → creator member row gets `role = superadmin` (replaces `role_id => null, is_owner => true`).
- `WorkspaceInvitationService` → `invite()` stores `role`; `register()` creates member with the invitation's `role`.
- `WorkspaceMemberService::updateRole` → updates `role` string.
- `WorkspaceMemberRepository` → `ownerCount()` becomes `superadminCount()`; `isOwner()` becomes role check used by `WorkspaceAdminRequest`; `existsForRole()` deleted (only used by role CRUD).
- `InviteWorkspaceMemberRequest` / `UpdateWorkspaceMemberRoleRequest` / `FilterWorkspaceMemberRequest` → validate `role` with `in:` rules instead of `role_id` exists-rules; encode the admin-vs-superadmin guards above.
- `User::workspaces()` and `Workspace::members()` pivots → `withPivot(['role'])`.
- `WorkspaceMemberResource` / `WorkspaceInvitationResource` → expose `role` string; drop `is_owner` and role object.
- Repository eager-loads of `role` relation removed.

## Testing

- Update workspace member + invitation feature tests for the `role` string.
- Delete role CRUD tests.
- New coverage: admin can invite/remove members; member cannot; admin cannot modify/remove a superadmin or assign superadmin; last-superadmin demote/remove blocked; workspace creator is superadmin; invitation accept assigns invited role.

## Out of Scope

- Per-endpoint permission enforcement on content routes (projects/leads/forms).
- App-level/global admin.
- Ownership-transfer endpoint (none exists today).
