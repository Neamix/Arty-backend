<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

class ResolveActiveWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->header('X-Workspace-Slug');

        if ($slug === null || $slug === '') {
            abort(403, 'A workspace slug header (X-Workspace-Slug) is required.');
        }

        $workspaceId = $request->user()?->workspaces()
            ->where('workspaces.slug', $slug)
            ->value('workspaces.id');

        if ($workspaceId === null) {
            abort(403, 'You are not a member of the requested workspace.');
        }

        Context::addHidden('active_workspace_id', $workspaceId);

        app(PermissionRegistrar::class)->setPermissionsTeamId($workspaceId);

        return $next($request);
    }
}
