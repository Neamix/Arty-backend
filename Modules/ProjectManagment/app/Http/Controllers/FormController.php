<?php

namespace Modules\ProjectManagment\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\ProjectManagment\Http\Requests\UpdateFormRequest;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Services\FormCacheService;
use Modules\ProjectManagment\Services\FormService;

class FormController extends Controller
{
    public function __construct(
        private FormService $formService,
        private FormCacheService $formCache,
    ) {}

    public function show(Project $project): JsonResponse
    {
        return response()->json(['data' => $this->formCache->get($project->workspace_id, $project->id)]);
    }

    public function upsert(UpdateFormRequest $request, Project $project): JsonResponse
    {
        $this->formService->updateForProject($project->id, $request->validated());

        return response()->json([
            'message' => 'Form saved successfully.',
            'data' => $this->formCache->get($project->workspace_id, $project->id),
        ]);
    }
}
