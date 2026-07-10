<?php

namespace Modules\ProjectManagment\Observers;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Modules\ProjectManagment\Models\Lead;
use Modules\ProjectManagment\Models\LeadAnswer;
use Modules\ProjectManagment\Services\LeadCacheService;

/**
 * ShouldHandleEventsAfterCommit defers every handler below until the
 * surrounding transaction commits, so a rollback never leaves cache
 * state built from uncommitted rows.
 */
class LeadCacheObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private LeadCacheService $leadCache) {}

    public function saved(Lead|LeadAnswer $model): void
    {
        if ($this->workspaceContextIsUnavailable()) {
            return;
        }

        $lead = $model instanceof Lead ? $model : $model->lead;

        if ($lead !== null) {
            $this->leadCache->refresh($lead);
        }
    }

    public function deleted(Lead|LeadAnswer $model): void
    {
        if ($model instanceof Lead) {
            $this->leadCache->forget($model);

            return;
        }

        if ($this->workspaceContextIsUnavailable()) {
            return;
        }

        if ($model->lead !== null) {
            $this->leadCache->refresh($model->lead);
        }
    }

    private function workspaceContextIsUnavailable(): bool
    {
        return Auth::check() && Context::getHidden('active_workspace_id') === null;
    }
}
