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
            if (empty($model->workspace_id)) {
                $model->workspace_id = Context::getHidden('active_workspace_id');
            }
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
