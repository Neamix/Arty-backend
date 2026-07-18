# Project Management System PRD

**Version:** 2.0  
**Status:** Ready for implementation planning  
**Backend:** Laravel  
**Module:** `Modules/ProjectManagment`  
**API prefix:** `/v1`  
**Primary scope:** Projects, project forms, fields, leads, comments, memberships, board reads, authorization, and caching

---

## 1. Product Overview

Build a production-ready project management module for a Laravel backend application.

A **Project** is the main domain container. Each project belongs to one workspace, has exactly one form, contains leads, has project-level members and roles, and can be viewed using two board modes:

- Sheet
- Calendar

The implementation must prioritize:

- Workspace isolation
- Explicit project-level authorization
- Transactional consistency
- Predictable caching
- Stable data contracts
- Maintainable module boundaries
- Scalable read patterns

---

## 2. Scope

The module must support:

- Create a project with its initial form fields in one request
- List, show, update, and soft-delete projects
- Manage the single form owned by each project
- Manage form fields and field options
- Create, read, update, and soft-delete leads
- Store typed lead answers
- Read and create lead comments and replies
- Manage project members and project-level roles
- Read projects in Sheet mode
- Read projects in Calendar mode
- Cache the project form
- Cache lead values
- Enforce workspace and project ownership at every nested level

---

## 3. Domain Model

```text
Workspace
  └── Project
        ├── ProjectMember
        ├── Form
        │     └── Field
        │           └── FieldOption
        └── Lead
              ├── LeadAnswer
              └── Comment
```

### Project

Core columns:

- `id`
- `workspace_id`
- `title`
- `description` nullable
- `avatar_name` nullable
- `created_by`
- timestamps
- soft deletes

Relationships:

- belongsTo Workspace
- belongsTo creator through `created_by`
- hasOne Form
- hasMany Leads
- hasMany ProjectMembers
- belongsToMany Users through ProjectMembers

### ProjectMember

Core columns:

- `id`
- `workspace_id`
- `project_id`
- `user_id`
- `role`
- timestamps

Supported roles:

- `admin`
- `member`
- `guest`

Constraints:

- A user may have only one membership per project.
- A project member must belong to the same workspace as the project.
- Project access requires an active ProjectMember record.

### Form

Core columns:

- `id`
- `workspace_id`
- `project_id`
- timestamps

Rules:

- Every project has exactly one form.
- `forms.project_id` must have a unique database constraint.
- The form is created in the same transaction as the project.
- A read request must never create a missing form.
- If a project form is unexpectedly missing, the application must report a data-integrity failure instead of silently creating one.

### Field

Core columns:

- `id`
- `workspace_id`
- `form_id`
- `label`
- `type`
- `is_required`
- `sort_order`
- `config` JSON nullable
- `default_value` JSON nullable
- `is_title`
- timestamps
- soft deletes

Supported types:

- `text`
- `select`
- `checkbox`
- `map`
- `date`
- `datetime`

### FieldOption

Core columns:

- `id`
- `workspace_id`
- `field_id`
- `label`
- `value`
- `sort_order`
- `is_active`
- timestamps

Rules:

- Options are ordered by `sort_order`.
- Only `select` and `checkbox` fields may have options.
- Choice fields require at least one active option.
- Removing an option through the API marks it inactive instead of physically deleting it.
- Historical lead answers remain valid after an option is renamed or deactivated.

### Lead

Core columns:

- `id`
- `workspace_id`
- `project_id`
- `due_date` nullable
- timestamps
- soft deletes

Relationships:

- belongsTo Project
- hasMany LeadAnswers
- hasMany Comments

### LeadAnswer

Core columns:

- `id`
- `workspace_id`
- `project_id`
- `lead_id`
- `field_id`
- `value` JSON nullable
- timestamps

Constraints:

- Unique index on `(lead_id, field_id)`.
- An answer field must belong to the lead project's form.
- One answer may exist per lead and field.

### Comment

Core columns:

- `id`
- `workspace_id`
- `project_id`
- `lead_id`
- `user_id`
- `parent_id` nullable
- `body`
- timestamps
- soft deletes

Relationships:

- belongsTo User
- belongsTo Lead
- belongsTo optional parent Comment
- hasMany replies

---

## 4. Project Creation Flow

The client submits:

- `title`
- optional `description`
- optional `avatar_name`
- `fields`, with at least one field

The initial fields payload must contain exactly one field with `is_title = true`.

Everything runs inside one database transaction:

1. Create the project under the authenticated user's active workspace.
2. Add the project creator as a project `admin`.
3. Create the project's single form.
4. Bulk-insert the submitted fields.
5. Bulk-insert field options where applicable.
6. Commit the transaction.
7. Build and write the complete form cache after the transaction commits.

If any database step fails:

- The project must not remain partially created.
- No project member, form, field, or option may remain.
- No cache entry may be written.

Bulk inserts do not trigger Eloquent model observers. Therefore, project creation must explicitly refresh the form cache after a successful commit.

---

## 5. Form and Field Rules

### Single Form Rule

- Each project owns exactly one form.
- Form reads return the existing form.
- Form updates modify the existing form.
- `GET`, `PUT`, and `PATCH` form endpoints must not perform find-or-create behavior.

### Title Field Rules

- Every active form must have exactly one active title field.
- Project creation must include exactly one title field.
- Marking another field as the title field clears `is_title` from the previous title field in the same transaction.
- The active title field cannot be deleted until another active field is assigned as title.
- A lead may be created only when its effective title is non-empty.

The effective title is resolved in this order:

1. The submitted answer for the title field
2. The title field's `default_value`

If neither produces a non-empty value, lead creation fails validation.

A non-empty default value is not mandatory when the request supplies a valid title answer.

### Field Validation

- `label` is required.
- `type` must be one of the supported field types.
- `sort_order` must be an integer.
- `config` must be valid JSON-compatible data.
- `default_value` must match the field type.
- Choice fields require at least one active option.
- Non-choice fields must not contain options.
- Choice defaults must reference valid active option IDs.

---

## 6. Lead Answer Data Contract

`lead_answers.value` is stored as JSON.

The value format depends on the field type.

### Text

```json
"Ahmed Hassan"
```

### Select

Store one stable FieldOption ID:

```json
42
```

### Checkbox

Store an array of stable FieldOption IDs:

```json
[42, 47]
```

### Map

```json
{
  "lat": 31.2001,
  "lng": 29.9187,
  "address": "Alexandria, Egypt"
}
```

### Date

Use `YYYY-MM-DD`:

```json
"2026-07-10"
```

### Datetime

Use ISO 8601 with timezone information:

```json
"2026-07-10T15:30:00+03:00"
```

### Stability Rules

- Choice answers store option IDs, not option labels.
- Renaming an option must not change existing answers.
- Deactivating an option must not erase historical answers.
- New lead submissions may reference only active options.
- Submitted values must be validated against the current field type.

---

## 7. Lead System

Lead CRUD is nested under:

```text
projects/{project}/leads
```

Nested ownership must be enforced:

- The lead must belong to the route project.
- The project must belong to the active workspace.
- The authenticated user must be an active member of the project.

### Lead Creation and Update

Lead creation and answer synchronization run inside a transaction.

The request provides answers as:

```json
{
  "answers": {
    "12": "Ahmed Hassan",
    "13": 42,
    "14": [47, 51]
  }
}
```

Rules:

- Every field ID must belong to the project's active form.
- Values must match their field types.
- Required fields must have valid non-empty values.
- The effective title must be non-empty.
- Answers are synchronized as `field_id => value`.
- Existing answers omitted from a full replacement request are removed.
- Partial updates must clearly distinguish between omitted and explicitly null values.
- The lead cache is refreshed only after the transaction commits.

### Lead Title Resolution

For normal valid data:

1. Title-field answer
2. Title-field default value

For legacy or damaged data only, read models may defensively fall back to:

3. First readable answer
4. Empty string

The fallback must not weaken write-time validation.

---

## 8. Caching Requirements

Caching must improve reads without becoming a second source of truth.

The database remains authoritative.

### Cache Keys

Recommended keys:

```text
workspace:{workspace_id}:project:{project_id}:form
workspace:{workspace_id}:lead:{lead_id}:values
```

### Form Cache

The form cache contains:

- Form metadata
- Active fields
- Active and historical option information needed to resolve stored answers
- Fields ordered by `sort_order`
- Options ordered by `sort_order`

Behavior:

- Write after project creation commits.
- Refresh after a form, field, or field option mutation commits.
- Reads use cache-first behavior.
- On a cache miss, load from the database and repopulate the cache.
- Cache refresh means rebuilding and replacing the full cached payload.

### Lead Values Cache

The lead values cache contains:

- Lead ID
- Project ID
- Due date
- Resolved title
- Answer map
- Any display metadata needed by board reads

Behavior:

- Write after lead creation commits.
- Refresh after lead or lead-answer updates commit.
- Remove or mark unavailable after lead soft deletion commits.
- On a cache miss, load from the database and repopulate the cache.

### Transaction Safety

Cache writes must occur only after successful database commits.

Acceptable approaches include:

- After-commit domain events
- Observers configured to run after commit
- Explicit post-commit cache refresh in orchestration services

Observers must not write cache entries before the transaction commits.

### Bulk Operations

Eloquent observers are not triggered by raw bulk inserts or updates.

Any service that performs a bulk database operation must explicitly refresh the affected cache after commit.

### Bulk Cache Reads

Board endpoints must not issue one cache request per lead.

Required read pattern:

1. Query the database for the paginated lead IDs.
2. Fetch all lead cache entries using `Cache::many`, Redis `MGET`, pipelining, or an equivalent bulk operation.
3. Rebuild missing entries in batches where practical.

An N+1 cache access pattern is not acceptable.

---

## 9. Board Modes

Each board mode has a dedicated read endpoint.

Both modes:

- Require project membership.
- Read the form from the form cache.
- Query the database for the requested lead IDs.
- Read lead values using bulk cache operations.
- Return no more than 40 leads per page.
- Return `has_more`.

### Sheet Mode

Endpoint:

```text
GET /v1/projects/{project}/sheet
```

Behavior:

- Google-Sheets-style response.
- Form field labels form the header row.
- Each lead is represented as one row.
- Fields are ordered by `sort_order`.
- Leads are paginated 40 per page.
- The response includes enough stable IDs for clients to map cells to fields and leads.

Recommended response structure:

```json
{
  "data": {
    "headers": [
      {
        "field_id": 12,
        "label": "Name",
        "type": "text"
      }
    ],
    "rows": [
      {
        "lead_id": 101,
        "due_date": "2026-07-15",
        "values": {
          "12": "Ahmed Hassan"
        }
      }
    ]
  },
  "meta": {
    "page": 1,
    "per_page": 40,
    "has_more": false
  }
}
```

### Calendar Mode

Endpoint:

```text
GET /v1/projects/{project}/calendar
```

Required query parameters:

- `start_date`
- `end_date`

Rules:

- Both values are required.
- Both values use `YYYY-MM-DD`.
- `end_date` must be the same as or later than `start_date`.
- The server must use the supplied range exactly.
- The server must not default, extend, replace, or calculate either date.
- The range is inclusive.
- Results are sorted by `due_date`.
- Results are paginated 40 per page.

The leads table must include an index suitable for project and due-date filtering, such as:

```text
(project_id, due_date)
```

---

## 10. Lead Comment System

Comments are nested under:

```text
projects/{project}/leads/{lead}/comments
```

MVP comment capabilities:

- List comments
- Create a top-level comment
- Create a reply

Editing and deleting comments through public API endpoints are outside the MVP.

The Comment model uses soft deletes to preserve future moderation capability and reply-chain integrity.

### Comment Rules

- `body` is required and must not be empty.
- `parent_id` is optional.
- A parent comment must belong to the same workspace, project, and lead.
- Guest members may read comments.
- Member and admin users may create comments and replies.
- Reads are ordered by `created_at`.
- Responses include author information and `parent_id`.
- Deleted comments may be represented by a tombstone when required to preserve thread structure.

---

## 11. Project Membership and Roles

A user must already belong to the project's workspace before being added to the project.

Adding a user to the workspace does not automatically grant project access.

Project access always requires a ProjectMember record.

### Default Role Inheritance

When a workspace user is added to a project without an explicit project role:

- Workspace `superadmin` or `admin` becomes project `admin`.
- Workspace `member` becomes project `member`.

The inherited role is evaluated only when the user is added.

After creation, the project role is independent from the workspace role.

### Project Role Permissions

| Capability | Guest | Member | Admin |
|---|---:|---:|---:|
| Read project | Yes | Yes | Yes |
| Read form and fields | Yes | Yes | Yes |
| Read leads and boards | Yes | Yes | Yes |
| Read comments | Yes | Yes | Yes |
| Create leads | No | Yes | Yes |
| Update leads and due dates | No | Yes | Yes |
| Delete leads | No | No | Yes |
| Create comments and replies | No | Yes | Yes |
| Update project metadata | No | No | Yes |
| Manage form, fields, and options | No | No | Yes |
| Add project members | No | No | Yes |
| Change project roles | No | No | Yes |
| Remove project members | No | No | Yes |

### Admin Safety Rules

- A project must always have at least one active project admin.
- The last project admin cannot be removed.
- The last project admin cannot be demoted.
- A user cannot demote or remove themselves when they are the last admin.
- Workspace administrators do not automatically bypass project membership.
- Project authorization is enforced before service execution.

---

## 12. Workspace Scoping and Security

Every domain table carries `workspace_id`.

Every model uses the existing `BelongsToWorkspace` trait.

Rules:

- Clients never submit `workspace_id`.
- The active workspace is resolved from the authenticated request context.
- All reads are constrained by the global workspace scope.
- Any foreign or out-of-workspace ID resolves as not found.
- Nested ownership is verified at every level.
- A lead must belong to the route project.
- A field must belong to the project's form.
- An option must belong to the route field.
- A comment must belong to the route lead and project.
- A parent comment must belong to the same route lead and project.
- Project membership authorization runs before services.
- Filter endpoints use dedicated Form Requests.
- Mass assignment must not permit workspace, ownership, or role escalation.

Security-sensitive operations must have explicit feature tests.

---

## 13. Deletion and Historical Data

### Soft-Deleted Models

Use soft deletes for:

- Project
- Lead
- Field
- Comment

### Field Options

Field options use `is_active`.

The DELETE option endpoint deactivates the option.

### Historical Integrity

- Soft-deleted fields remain resolvable for historical lead answers.
- Deactivated options remain resolvable for historical answers.
- Active form reads exclude soft-deleted fields.
- New submissions cannot reference deleted fields or inactive options.
- Deleting a project or lead must not leave readable cache entries.
- Deleting the current title field is rejected until another title field is assigned.

---

## 14. API Endpoints

All endpoints use:

- `workspace` middleware
- `/v1` prefix
- Explicit named routes
- No `apiResource`

### Projects

```text
GET    /v1/projects
POST   /v1/projects
GET    /v1/projects/{project}
PUT    /v1/projects/{project}
PATCH  /v1/projects/{project}
DELETE /v1/projects/{project}
```

Project list supports filtering by title.

### Boards

```text
GET /v1/projects/{project}/sheet
GET /v1/projects/{project}/calendar
```

Calendar requires `start_date` and `end_date`.

### Form

```text
GET   /v1/projects/{project}/form
PUT   /v1/projects/{project}/form
PATCH /v1/projects/{project}/form
```

These endpoints read or update the existing form. They do not create a missing form.

### Fields

```text
GET    /v1/projects/{project}/fields
POST   /v1/projects/{project}/fields
GET    /v1/projects/{project}/fields/{field}
PUT    /v1/projects/{project}/fields/{field}
PATCH  /v1/projects/{project}/fields/{field}
DELETE /v1/projects/{project}/fields/{field}
```

### Field Options

```text
GET    /v1/projects/{project}/fields/{field}/options
POST   /v1/projects/{project}/fields/{field}/options
GET    /v1/projects/{project}/fields/{field}/options/{option}
PUT    /v1/projects/{project}/fields/{field}/options/{option}
PATCH  /v1/projects/{project}/fields/{field}/options/{option}
DELETE /v1/projects/{project}/fields/{field}/options/{option}
```

DELETE deactivates the option.

### Leads

```text
GET    /v1/projects/{project}/leads
POST   /v1/projects/{project}/leads
GET    /v1/projects/{project}/leads/{lead}
PUT    /v1/projects/{project}/leads/{lead}
PATCH  /v1/projects/{project}/leads/{lead}
DELETE /v1/projects/{project}/leads/{lead}
```

### Comments

```text
GET  /v1/projects/{project}/leads/{lead}/comments
POST /v1/projects/{project}/leads/{lead}/comments
```

No public comment update or delete endpoint is included in the MVP.

### Project Members

```text
GET    /v1/projects/{project}/members
POST   /v1/projects/{project}/members
PATCH  /v1/projects/{project}/members/{projectMember}
DELETE /v1/projects/{project}/members/{projectMember}
```

---

## 15. Architecture Requirements

Use the module:

```text
Modules/ProjectManagment
```

Use strict layering:

```text
Controller → Service → Repository → Model
```

### Controllers

Controllers must:

- Handle HTTP concerns only
- Receive validated Form Request data
- Call one service operation
- Return API Resources
- Avoid business logic
- Avoid direct Eloquent queries

### Services

Services must:

- Own business rules
- Own transactions
- Orchestrate multiple repositories
- Enforce cross-entity consistency
- Dispatch after-commit events
- Coordinate cache refreshes where bulk operations bypass observers

### Repositories

Repositories must:

- Own Eloquent access
- Receive injected model instances
- Avoid resolving dependencies through `app()` or `resolve()`
- Expose domain-focused query methods
- Preserve workspace scopes unless a clearly authorized internal operation requires otherwise

### Models

Models must contain:

- Relationships
- Casts
- Enums
- Local scopes
- `scopeFilter` as the single entry point for supported filters

Models must not contain orchestration logic.

### Dependency Injection

Use constructor property promotion.

Do not use service-location patterns between layers.

### API Responses

Use Eloquent API Resources for all public responses.

Response shapes must be documented with examples.

---

## 16. Database and Index Requirements

Required tables:

- `projects`
- `project_members`
- `forms`
- `fields`
- `field_options`
- `leads`
- `lead_answers`
- `comments`

Every table includes `workspace_id`.

Important constraints and indexes include:

- Unique `forms.project_id`
- Unique `(project_id, user_id)` on project members
- Unique `(lead_id, field_id)` on lead answers
- Index `(workspace_id, project_id)` where applicable
- Index `(workspace_id, user_id)` on project members
- Index `(project_id, due_date)` on leads
- Index `(project_id, lead_id, created_at)` on comments
- Index `(field_id, sort_order)` on field options
- Index `(form_id, sort_order)` on fields

Foreign-key delete behavior must be chosen deliberately and tested.

Soft-delete requirements must not be defeated by accidental database cascades.

---

## 17. Required Acceptance Tests

At minimum, automated tests must prove:

### Workspace Isolation

- A user from workspace A cannot read a project from workspace B.
- A foreign workspace ID returns 404 rather than 403 where existence must not be disclosed.
- Nested resources from another workspace cannot be attached to local resources.

### Membership and Authorization

- A non-member cannot access a project.
- A guest can read but cannot mutate.
- A member can create and update leads.
- A member cannot delete leads.
- A member cannot manage fields or memberships.
- An admin can manage the project, form, fields, options, leads, and members.
- The last admin cannot be removed or demoted.

### Project Creation

- Project, creator membership, form, fields, and options are created atomically.
- A failure leaves no partial records.
- The form cache is written only after commit.
- Exactly one title field is required.

### Fields and Options

- Only choice fields accept options.
- Choice fields require active options.
- Renaming an option does not change historical answers.
- Deactivated options cannot be used in new answers.
- Changing the title field clears the previous title flag.
- The current title field cannot be deleted without replacement.

### Leads and Answers

- An answer cannot reference a field from another form.
- An answer value must match its field type.
- Required fields are enforced.
- A non-empty effective title is required.
- One answer per lead and field is enforced.
- A transaction rollback does not refresh lead cache.

### Comments

- A guest can read comments but cannot create them.
- A member can create comments and replies.
- A reply cannot reference a comment from another lead or project.
- Comment reads preserve parent relationships.

### Boards

- Sheet mode returns no more than 40 leads.
- Calendar requires both dates.
- Calendar uses the exact inclusive range supplied by the client.
- Calendar validates `end_date >= start_date`.
- Board reads use bulk cache operations rather than one cache call per lead.

### Cache Consistency

- Form cache refreshes after form, field, and option changes commit.
- Lead cache refreshes after lead and answer changes commit.
- Failed transactions do not produce cache state that differs from the database.
- Soft-deleted leads and projects do not remain readable from cache.

---

## 18. Deliverables

The implementation must include:

- Database migrations
- Models and enums
- Relationships and casts
- Model factories
- Seed/test data support
- Controllers
- Services
- Repositories
- Form Requests for every mutation and filter endpoint
- Policies or equivalent project-role authorization
- API Resources
- Explicit named routes
- Form cache implementation
- Lead values cache implementation
- After-commit cache refresh behavior
- Sheet board builder
- Calendar board builder
- Comment read/create support
- Project member role inheritance
- Last-admin safeguards
- Soft-delete behavior
- Feature and unit tests
- Example API requests and responses
- Architecture decision records for major persistence, authorization, and caching decisions

---

## 19. Suggested Architecture Decision Records

Create:

```text
docs/decisions/
├── 001-lead-answer-storage.md
├── 002-field-option-identifiers.md
├── 003-cache-consistency.md
├── 004-project-permissions.md
├── 005-soft-delete-strategy.md
└── 006-date-and-time-format.md
```

Each ADR should document:

- Context
- Decision
- Rationale
- Consequences
- Rejected alternatives

---

## 20. Definition of Done

A feature is complete only when:

- Acceptance criteria are satisfied.
- Workspace isolation is preserved.
- Project authorization is enforced.
- Relevant tests pass.
- Existing tests continue to pass.
- Cache state remains consistent with committed database state.
- No N+1 database or cache access pattern is introduced.
- API behavior is documented.
- No unrelated files are changed.
- Remaining risks and assumptions are reported.

The final implementation must be production-ready, maintainable, and designed for future scaling without sacrificing correctness in the MVP.