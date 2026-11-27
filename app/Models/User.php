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

        if ($this->role && $this->role->status === 'Active') {
            $hasMappingRows = $this->roleMappings()->where('role_id', $this->role_id)->exists();
            $primaryEffective = !$hasMappingRows || $this->activeRoleMappings()->where('role_id', $this->role_id)->exists();
            if ($primaryEffective && $this->role->hasPermissionTo($code)) {
                return true;
            }
        }

        if (SystemSetting::getVal('allow_multi_role_assignment', false)) {
            foreach ($this->activeRoleMappings()->get() as $mapping) {
                if ($mapping->role && $mapping->role->status === 'Active' && $mapping->role->hasPermissionTo($code)) {
                    return true;
                }
            }
        }

        return false;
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
