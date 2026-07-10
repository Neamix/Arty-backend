<?php

namespace Modules\ProjectManagment\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\ProjectManagment\Database\Factories\ProjectFactory;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\ProjectManagment\Observers\FormCacheObserver;

#[ObservedBy(FormCacheObserver::class)]
class Project extends Model
{
    use BelongsToWorkspace;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'workspace_id',
        'title',
        'description',
        'avatar_name',
        'created_by',
    ];

    public function form(): HasOne
    {
        return $this->hasOne(Form::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /**
     * Relationship name matches the {projectMember} route parameter so
     * scoped bindings resolve members through the route project.
     */
    public function projectMembers(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function fields(): HasManyThrough
    {
        return $this->hasManyThrough(Field::class, Form::class, 'project_id', 'form_id');
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        if (isset($filters['workspace_id'])) {
            $query->where('workspace_id', $filters['workspace_id']);
        }

        if (isset($filters['title'])) {
            $query->where('title', 'like', '%'.$filters['title'].'%');
        }

        return $query;
    }

    protected static function newFactory(): ProjectFactory
    {
        return ProjectFactory::new();
    }
}
