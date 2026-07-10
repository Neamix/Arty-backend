<?php

namespace Modules\ProjectManagment\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\ProjectManagment\Http\Requests\DestroyFieldRequest;
use Modules\ProjectManagment\Http\Requests\FilterFieldRequest;
use Modules\ProjectManagment\Http\Requests\StoreFieldRequest;
use Modules\ProjectManagment\Http\Requests\UpdateFieldRequest;
use Modules\ProjectManagment\Http\Resources\FieldResource;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Services\FieldService;

class FieldController extends Controller
{
    public function __construct(private FieldService $fieldService) {}

    public function index(FilterFieldRequest $request, Project $project): JsonResponse
    {
        $fields = $this->fieldService->filter($project->id, $request->validated());

        return response()->json([
            'data' => FieldResource::collection($fields),
        ]);
    }

    public function store(StoreFieldRequest $request, Project $project): JsonResponse
    {
        $field = $this->fieldService->create($project->id, $request->validated());

        return response()->json([
            'message' => 'Field created successfully.',
            'data' => new FieldResource($field),
        ], 201);
    }

    public function show(Project $project, Field $field): JsonResponse
    {
        return response()->json([
            'data' => new FieldResource($this->fieldService->find($field)),
        ]);
    }

    public function update(UpdateFieldRequest $request, Project $project, Field $field): JsonResponse
    {
        $updated = $this->fieldService->update($field, $request->validated());

        return response()->json([
            'message' => 'Field updated successfully.',
            'data' => new FieldResource($updated),
        ]);
    }

    public function destroy(DestroyFieldRequest $request, Project $project, Field $field): JsonResponse
    {
        $this->fieldService->delete($field);

        return response()->json([
            'message' => 'Field deleted successfully.',
        ]);
    }
}
