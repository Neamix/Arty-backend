<?php

namespace Modules\ProjectManagment\Services;

use Illuminate\Support\Facades\Cache;
use Modules\ProjectManagment\Http\Resources\FormResource;
use Modules\ProjectManagment\Repositories\FormRepository;

/**
 * Caches the full form (fields + options) per project.
 *
 * Written on project create, refreshed by FormCacheObserver whenever the
 * form, a field, or a field option changes.
 */
class FormCacheService
{
    /** @var int seven days — misses rebuild lazily, so expiry is safe */
    private const TTL = 604800;

    public function __construct(private FormRepository $formRepository) {}

    public function get(int $workspaceId, int $projectId): array
    {
        return Cache::remember(self::key($workspaceId, $projectId), self::TTL, fn () => $this->build($projectId));
    }

    public function refresh(int $workspaceId, int $projectId): array
    {
        $form = $this->build($projectId);

        Cache::put(self::key($workspaceId, $projectId), $form, self::TTL);

        return $form;
    }

    public function forget(int $workspaceId, int $projectId): void
    {
        Cache::forget(self::key($workspaceId, $projectId));
    }

    private static function key(int $workspaceId, int $projectId): string
    {
        return "workspace:{$workspaceId}:project:{$projectId}:form";
    }

    private function build(int $projectId): array
    {
        $form = $this->formRepository->findByProjectWithFields($projectId);

        return (new FormResource($form))->resolve();
    }
}
