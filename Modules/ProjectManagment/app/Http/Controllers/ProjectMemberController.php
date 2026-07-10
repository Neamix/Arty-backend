<?php

namespace Modules\ProjectManagment\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\ProjectManagment\Http\Requests\FilterProjectMemberRequest;
use Modules\ProjectManagment\Http\Requests\StoreProjectMemberRequest;
use Modules\ProjectManagment\Http\Requests\UpdateProjectMemberRequest;
use Modules\ProjectManagment\Http\Resources\ProjectMemberResource;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Models\ProjectMember;
use Modules\ProjectManagment\Services\ProjectMemberService;

class ProjectMemberController extends Controller
{
    public function __construct(private ProjectMemberService $projectMemberService) {}

    public function index(FilterProjectMemberRequest $request, Project $project): JsonResponse
    {
        $members = $this->projectMemberService->filter($project, $request->validated());

        return ProjectMemberResource::collection($members)->response();
    }

    public function store(StoreProjectMemberRequest $request, Project $project): JsonResponse
    {
        $member = $this->projectMemberService->add($project, $request->validated());

        return (new ProjectMemberResource($member))
            ->additional(['message' => 'Member added successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateProjectMemberRequest $request, Project $project, ProjectMember $projectMember): JsonResponse
    {
        $member = $this->projectMemberService->changeRole($projectMember, $request->validated('role'));

        return (new ProjectMemberResource($member))
            ->additional(['message' => 'Member role updated successfully.'])
            ->response();
    }

    public function destroy(Project $project, ProjectMember $projectMember): JsonResponse
    {
        $this->projectMemberService->remove($projectMember);

        return response()->json([
            'message' => 'Member removed successfully.',
        ]);
    }
}
