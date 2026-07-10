<?php

namespace Modules\ProjectManagment\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\ProjectManagment\Models\Comment;

class CommentRepository
{
    public function __construct(private Comment $comment) {}

    public function filter(array $filters): Collection
    {
        return $this->comment
            ->filter($filters)
            ->with('user')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    public function create(array $data): Comment
    {
        return $this->comment->create($data)->load('user');
    }

    public function findForLead(int $commentId, int $leadId): ?Comment
    {
        return $this->comment
            ->where('id', $commentId)
            ->where('lead_id', $leadId)
            ->first();
    }
}
