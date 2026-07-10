<?php

namespace Modules\ProjectManagment\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\ProjectManagment\Http\Requests\ShowProjectModeRequest;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Services\BoardService;

class BoardController extends Controller
{
    public function __construct(private BoardService $boardService) {}

    public function sheet(ShowProjectModeRequest $request, Project $project): JsonResponse
    {
        return response()->json([
            'data' => $this->boardService->sheet($project->id),
        ]);
    }

    public function calendar(ShowProjectModeRequest $request, Project $project): JsonResponse
    {
        return response()->json([
            'data' => $this->boardService->calendar(
                $project->id,
                $request->validated('start_date'),
                $request->validated('end_date'),
            ),
        ]);
    }
}
