<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $guarded = [];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'password'      => 'hashed',
        'last_login_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        $flush = fn (User $user) => static::clearPermissionCache($user->id);
        static::saved($flush);
        static::deleted($flush);
    }

    public static function clearPermissionCache(?int $userId = null): void
    {
        if (!app()->bound('request')) {
            return;
        }
        $attrs = request()->attributes;
        if ($userId === null) {
            $attrs->remove('_memo_user_perm_ctx');
            $attrs->remove('_memo_user_perm_results');
            return;
        }
        $ctx = $attrs->get('_memo_user_perm_ctx', []);
        unset($ctx[$userId]);
        $attrs->set('_memo_user_perm_ctx', $ctx);

        $results = $attrs->get('_memo_user_perm_results', []);
        foreach (array_keys($results) as $key) {
            if (str_starts_with((string) $key, $userId.':')) {
                unset($results[$key]);
            }
        }
        $attrs->set('_memo_user_perm_results', $results);
    }

    /**
     * Load this user's primary role-mapping state and active mappings once per request.
     *
     * @return array{has_mapping_rows: bool, active_mappings: \Illuminate\Database\Eloquent\Collection}
     */
    private function getPermissionMappingContext(): array
    {
        $userId = (int) $this->id;
        $roleId = (int) $this->role_id;
        $cacheKey = "{$userId}:{$roleId}";

        $resolve = function () use ($roleId): array {
            $hasMappingRows = $roleId > 0
                ? $this->roleMappings()->where('role_id', $roleId)->exists()
                : false;
            $activeMappings = $this->activeRoleMappings()->get();

            return [
                'has_mapping_rows' => $hasMappingRows,
                'active_mappings'  => $activeMappings,
            ];
        };

        if ($userId > 0 && app()->bound('request')) {
            $attrs = request()->attributes;
            $all = $attrs->get('_memo_user_perm_ctx', []);
            if (array_key_exists($cacheKey, $all)) {
                return $all[$cacheKey];
            }

            $all[$cacheKey] = $resolve();
            $attrs->set('_memo_user_perm_ctx', $all);

            return $all[$cacheKey];
        }

        return $resolve();
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function roleMappings()
    {
        return $this->hasMany(UserRoleMapping::class, 'user_id')->orderByDesc('is_primary')->orderByDesc('id');
    }

    public function activeRoleMappings()
    {
        $now = now();
        return $this->hasMany(UserRoleMapping::class, 'user_id')
            ->where('assignment_status', 'Active')
            ->where(function ($q) use ($now) {
                $q->whereNull('effective_from')->orWhere('effective_from', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $now);
            })
            ->with('role');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function plant()
    {
        return $this->belongsTo(Plant::class);
    }

    public function notifications()
    {
        return $this->hasMany(\App\Models\Notification::class, 'user_id');
    }

    public function unreadNotifications()
    {
        return $this->hasMany(\App\Models\Notification::class, 'user_id')->where('is_read', false);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role && (
            in_array(strtolower((string) $this->role->role_code), ['super_admin', 'super admin'], true) ||
            strtolower((string) $this->role->role_name) === 'super admin'
        );
    }

    public function hasPermission(string $code): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $userId = (int) $this->id;
        $roleId = (int) $this->role_id;
        $resultKey = "{$userId}:{$roleId}:{$code}";

        if ($userId > 0 && app()->bound('request')) {
            $results = request()->attributes->get('_memo_user_perm_results', []);
            if (array_key_exists($resultKey, $results)) {
                return $results[$resultKey];
            }
        }

        $allowed = false;
        $ctx = $this->getPermissionMappingContext();

        if ($this->role && $this->role->status === 'Active') {
            $hasMappingRows = $ctx['has_mapping_rows'];
            $primaryEffective = !$hasMappingRows || $ctx['active_mappings']->contains('role_id', $roleId);
            if ($primaryEffective && $this->role->hasPermissionTo($code)) {
                $allowed = true;
            }
        }

        if (!$allowed && SystemSetting::getVal('allow_multi_role_assignment', false)) {
            foreach ($ctx['active_mappings'] as $mapping) {
                if ($mapping->role && $mapping->role->status === 'Active' && $mapping->role->hasPermissionTo($code)) {
                    $allowed = true;
                    break;
                }
            }
        }

        if ($userId > 0 && app()->bound('request')) {
            $results = request()->attributes->get('_memo_user_perm_results', []);
            $results[$resultKey] = $allowed;
            request()->attributes->set('_memo_user_perm_results', $results);
        }

        return $allowed;
    }

    public function hasAnyPermission(array $codes): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        foreach ($codes as $code) {
            if ($this->hasPermission($code)) {
                return true;
            }
        }

        return false;
    }

    public function isActive(): bool
    {
        if ($this->status !== 'Active') {
            return false;
        }

        if (!empty($this->user_status) && $this->user_status !== 'Active') {
            return false;
        }

        if ($this->role && $this->role->status !== 'Active') {
            return false;
        }

        return true;
    }

    public function getEmployeeCodeAttribute()
    {
        return $this->attributes['user_id'] ?? null;
    }

    public function setEmployeeCodeAttribute($value)
    {
        if (!empty($value)) {
            $this->attributes['user_id'] = $value;
        }
    }
}
