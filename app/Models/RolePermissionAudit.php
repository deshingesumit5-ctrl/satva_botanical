<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RolePermissionAudit extends Model
{
    public $timestamps = false;
    protected $table = 'role_permission_audits';
    protected $guarded = [];

    protected $casts = [
        'old_permission' => 'boolean',
        'new_permission' => 'boolean',
        'changed_at'     => 'datetime',
    ];

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function changedByUser()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
