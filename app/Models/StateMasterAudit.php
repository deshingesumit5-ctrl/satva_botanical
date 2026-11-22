<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StateMasterAudit extends Model
{
    protected $table = 'state_master_audit';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'changed_at' => 'datetime',
    ];

    public function state()
    {
        return $this->belongsTo(StateMaster::class, 'state_id');
    }

    public function changedByUser()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
