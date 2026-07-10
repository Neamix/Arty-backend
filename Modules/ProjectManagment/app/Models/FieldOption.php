<?php

namespace Modules\ProjectManagment\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\ProjectManagment\Database\Factories\FieldOptionFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\ProjectManagment\Observers\FormCacheObserver;

#[ObservedBy(FormCacheObserver::class)]
class FieldOption extends Model
{
    use BelongsToWorkspace;
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'field_id',
        'label',
        'value',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        if (isset($filters['field_id'])) {
            $query->where('field_id', $filters['field_id']);
        }

        if (isset($filters['label'])) {
            $query->where('label', 'like', '%'.$filters['label'].'%');
        }

        if (isset($filters['value'])) {
            $query->where('value', $filters['value']);
        }

        return $query;
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(Field::class);
    }

    protected static function newFactory(): FieldOptionFactory
    {
        return FieldOptionFactory::new();
    }
}
