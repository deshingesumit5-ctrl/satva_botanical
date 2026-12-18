<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserRoleMapping extends Model
{
    protected $table = 'user_role_mappings';
    protected $guarded = [];

    protected $casts = [
        'is_primary'     => 'boolean',
        'effective_from' => 'datetime',
        'effective_to'   => 'datetime',
        'assigned_at'    => 'datetime',
    ];

    protected static function booted(): void
    {
        $flush = fn (UserRoleMapping $mapping) => User::clearPermissionCache($mapping->user_id);
        static::saved($flush);
        static::deleted($flush);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function assignedByUser()
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function isCurrentlyEffective(): bool
    {
        if ($this->assignment_status !== 'Active') {
            return false;
        }
        $now = now();
        if ($this->effective_from && $this->effective_from->gt($now)) {
            return false;
        }
        if ($this->effective_to && $this->effective_to->lt($now)) {
            return false;
        }
        return true;
    }
}
