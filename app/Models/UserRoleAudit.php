<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserRoleAudit extends Model
{
    public $timestamps = false;
    protected $table = 'user_role_audits';
    protected $guarded = [];

    protected $casts = [
        'changed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function oldRole()
    {
        return $this->belongsTo(Role::class, 'old_role_id');
    }

    public function newRole()
    {
        return $this->belongsTo(Role::class, 'new_role_id');
    }

    public function changedByUser()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
