<?php

namespace App\Models\Concerns;

use App\Models\Scopes\WorkspaceScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Context;
use Modules\UserManagement\Models\Workspace;

/**
 * @mixin Model
 *
 * @method static void addGlobalScope(Scope $scope)
 * @method static void creating(callable $callback)
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope(new WorkspaceScope);

        static::creating(function (Model $model): void {
            $activeWorkspaceId = Context::getHidden('active_workspace_id');

            // Inside a workspace-scoped request the active workspace always
            // wins, so a mass-assigned workspace_id can never escalate into
            // another workspace. Flows without workspace context (console,
            // registration, invitation acceptance) keep the supplied value.
            if ($activeWorkspaceId !== null) {
                $model->workspace_id = $activeWorkspaceId;
            }
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
