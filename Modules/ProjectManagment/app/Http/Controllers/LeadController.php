<?php

namespace Modules\ProjectManagment\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\ProjectManagment\Http\Requests\DestroyLeadRequest;
use Modules\ProjectManagment\Http\Requests\FilterLeadRequest;
use Modules\ProjectManagment\Http\Requests\ShowLeadRequest;
use Modules\ProjectManagment\Http\Requests\StoreLeadRequest;
use Modules\ProjectManagment\Http\Requests\UpdateLeadRequest;
use Modules\ProjectManagment\Models\Lead;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Services\LeadService;

class LeadController extends Controller
{
    public function __construct(private LeadService $leadService) {}

    public function index(FilterLeadRequest $request, Project $project): JsonResponse
    {
        $leads = $this->leadService->filter($project, $request->validated());

        return response()->json($leads);
    }

    public function store(StoreLeadRequest $request, Project $project): JsonResponse
    {
        $lead = $this->leadService->create($project, $request->validated());

        return response()->json([
            'message' => 'Lead created successfully.',
            'data' => $lead,
        ], 201);
    }

    public function show(ShowLeadRequest $request, Project $project, Lead $lead): JsonResponse
    {
        return response()->json([
            'data' => $this->leadService->find($lead),
        ]);
    }

    public function update(UpdateLeadRequest $request, Project $project, Lead $lead): JsonResponse
    {
        $updated = $this->leadService->update($project, $lead, $request->validated());

        return response()->json([
            'message' => 'Lead updated successfully.',
            'data' => $updated,
        ]);
    }

    public function destroy(DestroyLeadRequest $request, Project $project, Lead $lead): JsonResponse
    {
        $this->leadService->delete($lead);

        return response()->json([
            'message' => 'Lead deleted successfully.',
        ]);
    }
}
