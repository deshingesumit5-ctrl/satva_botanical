<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryAuditLog extends Model
{
    public $timestamps = false;
    protected $table = 'inventory_audit_logs';
    protected $guarded = [];

    protected $casts = [
        'performed_at' => 'datetime',
    ];
}
