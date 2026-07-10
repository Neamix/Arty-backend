<?php

namespace Modules\ProjectManagment\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\ProjectManagment\Http\Requests\FilterCommentRequest;
use Modules\ProjectManagment\Http\Requests\StoreCommentRequest;
use Modules\ProjectManagment\Http\Resources\CommentResource;
use Modules\ProjectManagment\Models\Lead;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Services\CommentService;

class CommentController extends Controller
{
    public function __construct(private CommentService $commentService) {}

    public function index(FilterCommentRequest $request, Project $project, Lead $lead): JsonResponse
    {
        $comments = $this->commentService->listForLead($lead, $request->validated());

        return CommentResource::collection($comments)->response();
    }

    public function store(StoreCommentRequest $request, Project $project, Lead $lead): JsonResponse
    {
        $comment = $this->commentService->create($lead, $request->validated());

        return (new CommentResource($comment))
            ->additional(['message' => 'Comment created successfully.'])
            ->response()
            ->setStatusCode(201);
    }
}
