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

    public function get(int $projectId): array
    {
        return Cache::remember(self::key($projectId), self::TTL, fn () => $this->build($projectId));
    }

    public function refresh(int $projectId): array
    {
        $form = $this->build($projectId);

        Cache::put(self::key($projectId), $form, self::TTL);

        return $form;
    }

    public function forget(int $projectId): void
    {
        Cache::forget(self::key($projectId));
    }

    private static function key(int $projectId): string
    {
        return "form:{$projectId}";
    }

    private function build(int $projectId): array
    {
        $form = $this->formRepository->findByProjectWithFields($projectId);

        return (new FormResource($form))->resolve();
    }
}
