<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialAuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'material_audit_logs';
    protected $guarded = [];

    protected $casts = [
        'performed_at' => 'datetime',
    ];

    public function material()
    {
        return $this->belongsTo(Material::class, 'material_id');
    }

    public function performedByUser()
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
