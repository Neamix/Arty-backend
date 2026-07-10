<?php

namespace Modules\ProjectManagment\Repositories;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Modules\ProjectManagment\Models\Lead;

class LeadRepository
{
    public function __construct(private Lead $lead) {}

    public function filter(array $filters, int $perPage = 30): CursorPaginator
    {
        $query = $this->lead->filter($filters)
            ->when(
                ($filters['sort'] ?? null) === 'due_date',
                fn ($query) => $query->orderBy('due_date')->orderBy('id'),
                fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'),
            );

        return $query->cursorPaginate($perPage);
    }

    public function find(int $id): Lead
    {
        return $this->lead->findOrFail($id);
    }

    public function create(array $data): Lead
    {
        return $this->lead->create($data);
    }

    public function update(Lead $lead, array $data): Lead
    {
        $lead->update($data);

        return $lead->refresh();
    }

    public function delete(Lead $lead): void
    {
        $lead->delete();
    }

    public function syncAnswers(Lead $lead, array $answers): void
    {
        $rows = [];
        $now = now();

        foreach ($answers as $fieldId => $value) {
            $rows[] = [
                'workspace_id' => $lead->workspace_id,
                'lead_id' => $lead->id,
                'field_id' => $fieldId,
                // Bulk upsert bypasses Eloquent casts, so encode like the json cast would.
                'value' => $value === null ? null : json_encode($value),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $lead->answers()->whereNotIn('field_id', array_keys($answers))->delete();

        if ($rows !== []) {
            $lead->answers()->upsert($rows, ['lead_id', 'field_id'], ['value', 'updated_at']);
        }

        $lead->touch();
        $lead->unsetRelation('answers');
    }
}
