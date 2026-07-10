# Project board modes

Projects expose two read-only board modes. Both load the form structure from
`form:{project_id}` and each lead row from `lead_values:{lead_id}`.

## Sheet

`GET /api/v1/projects/{project}/sheet`

```json
{
  "data": {
    "mode": "sheet",
    "form": {"id": 4, "project_id": 8, "name": "Intake", "fields": []},
    "headers": [
      {"field_id": 12, "label": "Name", "type": "text"}
    ],
    "leads": {
      "data": [
        {
          "id": 31,
          "project_id": 8,
          "title": "Acme",
          "due_date": "2026-07-10T09:00:00.000000Z",
          "answers": [{"field_id": 12, "value": "Acme"}]
        }
      ]
    },
    "has_more": false
  }
}
```

The cursor paginator returns 40 leads per request.

## Calendar

`GET /api/v1/projects/{project}/calendar?week_start=2026-07-06`

```json
{
  "data": {
    "mode": "calendar",
    "form": {"id": 4, "project_id": 8, "name": "Intake", "fields": []},
    "week": {"starts_at": "2026-07-06", "ends_at": "2026-07-12"},
    "leads": {"data": []},
    "has_more": false
  }
}
```

`week_start` is required. The server normalizes it to the containing
Monday-through-Sunday window and orders matching leads by `due_date`.
