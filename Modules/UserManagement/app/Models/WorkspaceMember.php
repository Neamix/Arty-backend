<?php

namespace Modules\UserManagement\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceMember extends Model
{
    use BelongsToWorkspace;

    public const ROLE_SUPERADMIN = 'superadmin';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_MEMBER = 'member';

    public const ROLES = [self::ROLE_SUPERADMIN, self::ROLE_ADMIN, self::ROLE_MEMBER];

    public const MANAGER_ROLES = [self::ROLE_SUPERADMIN, self::ROLE_ADMIN];

    public const ASSIGNABLE_ROLES = [self::ROLE_ADMIN, self::ROLE_MEMBER];

    protected $fillable = [
        'workspace_id',
        'user_id',
        'role',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isSuperadmin(): bool
    {
        return $this->role === self::ROLE_SUPERADMIN;
    }

    public function canManageMembers(): bool
    {
        return in_array($this->role, self::MANAGER_ROLES, true);
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        if (isset($filters['workspace_id'])) {
            $query->where('workspace_id', $filters['workspace_id']);
        }

        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (isset($filters['email'])) {
            $query->whereHas('user', fn (Builder $userQuery) => $userQuery->where('email', 'like', '%'.$filters['email'].'%'));
        }

        if (isset($filters['role'])) {
            $query->where('role', $filters['role']);
        }

        return $query;
    }
}
