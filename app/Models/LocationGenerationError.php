<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LocationGenerationError extends Model
{
    protected $table = 'location_generation_errors';

    protected $guarded = [];

    protected $casts = [
        'is_inventory_storage' => 'boolean',
        'resolved'             => 'boolean',
        'failed_at'            => 'datetime',
    ];

    public function generation()
    {
        return $this->belongsTo(LocationGenerationLog::class, 'generation_id');
    }

    public function locationType()
    {
        return $this->belongsTo(LocationType::class, 'location_type_id');
    }
}
