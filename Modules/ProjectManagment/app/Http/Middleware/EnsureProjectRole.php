<?php

namespace Modules\ProjectManagment\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Models\ProjectMember;
use Symfony\Component\HttpFoundation\Response;

class EnsureProjectRole
{
    private const HIERARCHY = [
        ProjectMember::ROLE_GUEST => 1,
        ProjectMember::ROLE_MEMBER => 2,
        ProjectMember::ROLE_ADMIN => 3,
    ];

    public function handle(Request $request, Closure $next, string $minimumRole): Response
    {
        $project = $this->resolveProject($request);

        $membership = ProjectMember::query()
            ->where('project_id', $project->id)
            ->where('user_id', $request->user()->id)
            ->first();

        if ($membership === null) {
            abort(403, 'You are not a member of this project.');
        }

        if (self::HIERARCHY[$membership->role] < self::HIERARCHY[$minimumRole]) {
            abort(403, 'Your project role does not allow this action.');
        }

        $request->attributes->set('project_membership', $membership);

        return $next($request);
    }

    /**
     * Resolves through the workspace-scoped query first so a foreign or
     * deleted project stays a 404 and existence is never disclosed.
     */
    private function resolveProject(Request $request): Project
    {
        $parameter = $request->route('project');

        return $parameter instanceof Project
            ? $parameter
            : Project::query()->findOrFail((int) $parameter);
    }
}
