<?php

namespace Modules\ProjectManagment\Services;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Facades\Cache;
use Modules\ProjectManagment\Http\Resources\LeadResource;
use Modules\ProjectManagment\Models\Lead;

/**
 * Caches a lead's values (title, due_date, answers) per lead.
 *
 * Refresh is called explicitly from LeadService because answers are written
 * with bulk upserts, which fire no Eloquent events an observer could catch.
 */
class LeadCacheService
{
    /** @var int seven days — misses rebuild lazily, so expiry is safe */
    private const TTL = 604800;

    public function get(Lead $lead): array
    {
        return Cache::remember(self::key($lead), self::TTL, fn () => $this->build($lead));
    }

    public function refresh(Lead $lead): array
    {
        $values = $this->build($lead);

        Cache::put(self::key($lead), $values, self::TTL);

        return $values;
    }

    public function forget(Lead $lead): void
    {
        Cache::forget(self::key($lead));
    }

    /**
     * Board reads fetch every page entry in one bulk cache call and only
     * rebuild the misses — never one cache round-trip per lead.
     */
    public function page(CursorPaginator $leads): array
    {
        $collection = $leads->getCollection();
        $keys = $collection->map(fn (Lead $lead) => self::key($lead))->all();
        $cached = $keys === [] ? [] : Cache::many($keys);

        $rebuilt = [];
        $values = [];

        foreach ($collection->values() as $index => $lead) {
            $entry = $cached[$keys[$index]] ?? null;

            if ($entry === null) {
                $entry = $this->build($lead);
                $rebuilt[$keys[$index]] = $entry;
            }

            $values[] = $entry;
        }

        if ($rebuilt !== []) {
            Cache::putMany($rebuilt, self::TTL);
        }

        $nextCursor = $leads->nextCursor();
        $previousCursor = $leads->previousCursor();

        return [
            'data' => $values,
            'path' => $leads->path(),
            'per_page' => $leads->perPage(),
            'next_cursor' => $nextCursor?->encode(),
            'next_page_url' => $nextCursor === null ? null : $leads->url($nextCursor),
            'prev_cursor' => $previousCursor?->encode(),
            'prev_page_url' => $previousCursor === null ? null : $leads->url($previousCursor),
        ];
    }

    private static function key(Lead $lead): string
    {
        return "workspace:{$lead->workspace_id}:lead:{$lead->id}:values";
    }

    private function build(Lead $lead): array
    {
        $lead->load('answers.field');
        $lead->setRelation('answers', $lead->answers->sortBy('field.sort_order')->values());

        return (new LeadResource($lead))->resolve();
    }
}
