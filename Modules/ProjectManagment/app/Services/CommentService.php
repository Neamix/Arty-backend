<?php

namespace Modules\ProjectManagment\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\ProjectManagment\Models\Comment;
use Modules\ProjectManagment\Models\Lead;
use Modules\ProjectManagment\Repositories\CommentRepository;

class CommentService
{
    public function __construct(private CommentRepository $commentRepository) {}

    public function listForLead(Lead $lead, array $filters): Collection
    {
        return $this->commentRepository->filter([...$filters, 'lead_id' => $lead->id]);
    }

    public function create(Lead $lead, array $data): Comment
    {
        if (isset($data['parent_id'])) {
            $parent = $this->commentRepository->findForLead($data['parent_id'], $lead->id);

            if ($parent === null) {
                throw ValidationException::withMessages([
                    'parent_id' => 'The parent comment must belong to the same lead.',
                ]);
            }
        }

        return $this->commentRepository->create([
            'project_id' => $lead->project_id,
            'lead_id' => $lead->id,
            'user_id' => Auth::id(),
            'parent_id' => $data['parent_id'] ?? null,
            'body' => $data['body'],
        ]);
    }
}
