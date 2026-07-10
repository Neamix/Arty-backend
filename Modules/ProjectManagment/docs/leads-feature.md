# Project leads

Leads belong directly to projects and are addressed through:

`/api/v1/projects/{project}/leads/{lead?}`

All CRUD routes are explicitly named. Nested ownership is checked by the
service layer; a lead from another project or workspace returns `404`.

## Create example

```http
POST /api/v1/projects/8/leads
Content-Type: application/json

{
  "due_date": "2026-07-10 09:00:00",
  "answers": [
    {"field_id": 12, "value": "Acme"},
    {"field_id": 13, "value": "lead@example.com"}
  ]
}
```

```json
{
  "message": "Lead created successfully.",
  "data": {
    "id": 31,
    "project_id": 8,
    "title": "Acme",
    "due_date": "2026-07-10T09:00:00.000000Z",
    "answers": [
      {"field_id": 12, "value": "Acme"},
      {"field_id": 13, "value": "lead@example.com"}
    ]
  }
}
```

Submitted answers are synchronized transactionally. Omitted answers are
removed, while the title-field answer is always retained (with `null` when it
was not submitted). The title falls back to the title field's default value.

The complete lead value payload is cached at `lead_values:{lead_id}`. Lead and
answer model observers refresh or remove this entry after mutations.
