<?php

namespace Modules\ProjectManagment\Observers;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Modules\ProjectManagment\Models\Field;
use Modules\ProjectManagment\Models\FieldOption;
use Modules\ProjectManagment\Models\Form;
use Modules\ProjectManagment\Models\Project;
use Modules\ProjectManagment\Services\FormCacheService;

/**
 * ShouldHandleEventsAfterCommit defers every handler below until the
 * surrounding transaction commits, so a rollback never leaves cache
 * state built from uncommitted rows.
 */
class FormCacheObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private FormCacheService $formCache) {}

    public function saved(Model $model): void
    {
        if ($model instanceof Project || $this->workspaceContextIsUnavailable()) {
            return;
        }

        $projectId = $this->projectId($model);

        if ($projectId !== null) {
            $this->formCache->refresh($model->workspace_id, $projectId);
        }
    }

    public function deleted(Model $model): void
    {
        $projectId = $this->projectId($model);

        if ($projectId === null) {
            return;
        }

        if ($model instanceof Project || $model instanceof Form) {
            $this->formCache->forget($model->workspace_id, $projectId);

            return;
        }

        if ($this->workspaceContextIsUnavailable()) {
            return;
        }

        $this->formCache->refresh($model->workspace_id, $projectId);
    }

    private function projectId(Model $model): ?int
    {
        return match (true) {
            $model instanceof Project => $model->id,
            $model instanceof Form => $model->project_id,
            $model instanceof Field => $model->form?->project_id,
            $model instanceof FieldOption => $model->field?->form?->project_id,
            default => null,
        };
    }

    private function workspaceContextIsUnavailable(): bool
    {
        return Auth::check() && Context::getHidden('active_workspace_id') === null;
    }
}
