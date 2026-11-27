<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PermissionChangeRequest extends Model
{
    protected $table = 'permission_change_requests';
    protected $guarded = [];

    protected $casts = [
        'requested_permissions' => 'array',
        'requested_at'          => 'datetime',
        'reviewed_at'           => 'datetime',
    ];

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
