<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorageLocationAudit extends Model
{
    public $timestamps = false;

    protected $table = 'storage_location_audits';

    protected $guarded = [];

    protected $casts = [
        'modified_at' => 'datetime',
    ];

    public function location()
    {
        return $this->belongsTo(StorageLocation::class, 'storage_location_id');
    }

    public function modifiedByUser()
    {
        return $this->belongsTo(User::class, 'modified_by');
    }
}
