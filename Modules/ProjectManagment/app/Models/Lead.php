<?php

namespace Modules\ProjectManagment\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\ProjectManagment\Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\ProjectManagment\Observers\LeadCacheObserver;

#[ObservedBy(LeadCacheObserver::class)]
class Lead extends Model
{
    use BelongsToWorkspace;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'workspace_id',
        'project_id',
        'due_date',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'datetime',
        ];
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        if (isset($filters['project_id'])) {
            $query->where('project_id', $filters['project_id']);
        }

        if (isset($filters['due_from'])) {
            $query->where('due_date', '>=', $filters['due_from']);
        }

        if (isset($filters['due_to'])) {
            $query->where('due_date', '<=', $filters['due_to']);
        }

        if (! empty($filters['answers'])) {
            foreach ($filters['answers'] as $field) {
                $query->whereHas('answers', function (Builder $answers) use ($field): void {
                    $answers->where('field_id', $field['field_id'])
                        ->where('value', json_encode($field['value']));
                });
            }
        }

        return $query;
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(LeadAnswer::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function title(): string
    {
        $titleAnswer = $this->answers->first(fn (LeadAnswer $answer) => $answer->field->is_title);

        if ($titleAnswer !== null && filled($titleAnswer->value)) {
            return $titleAnswer->value;
        }

        if ($titleAnswer !== null && filled($titleAnswer->field->default_value)) {
            return $titleAnswer->field->default_value;
        }

        return (string) ($this->answers->first(fn (LeadAnswer $answer) => filled($answer->value))?->value ?? '');
    }

    protected static function newFactory(): LeadFactory
    {
        return LeadFactory::new();
    }
}
