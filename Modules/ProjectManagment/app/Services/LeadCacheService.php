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
        return Cache::remember(self::key($lead->id), self::TTL, fn () => $this->build($lead));
    }

    public function refresh(Lead $lead): array
    {
        $values = $this->build($lead);

        Cache::put(self::key($lead->id), $values, self::TTL);

        return $values;
    }

    public function forget(int $leadId): void
    {
        Cache::forget(self::key($leadId));
    }

    public function page(CursorPaginator $leads): array
    {
        $nextCursor = $leads->nextCursor();
        $previousCursor = $leads->previousCursor();

        return [
            'data' => $leads->getCollection()
                ->map(fn (Lead $lead) => $this->get($lead))
                ->values()
                ->all(),
            'path' => $leads->path(),
            'per_page' => $leads->perPage(),
            'next_cursor' => $nextCursor?->encode(),
            'next_page_url' => $nextCursor === null ? null : $leads->url($nextCursor),
            'prev_cursor' => $previousCursor?->encode(),
            'prev_page_url' => $previousCursor === null ? null : $leads->url($previousCursor),
        ];
    }

    private static function key(int $leadId): string
    {
        return "lead_values:{$leadId}";
    }

    private function build(Lead $lead): array
    {
        $lead->load('answers.field');
        $lead->setRelation('answers', $lead->answers->sortBy('field.sort_order')->values());

        return (new LeadResource($lead))->resolve();
    }
}
