<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LocationGenerationLog extends Model
{
    protected $table = 'location_generation_logs';

    protected $guarded = [];

    protected $casts = [
        'configuration_version' => 'integer',
        'additional_count'      => 'integer',
        'generate_descendants'  => 'boolean',
        'starting_number'       => 'integer',
        'expected_count'        => 'integer',
        'existing_count'        => 'integer',
        'new_count'             => 'integer',
        'generated_count'       => 'integer',
        'failed_count'          => 'integer',
        'level_progress_json'   => 'array',
        'started_at'            => 'datetime',
        'completed_at'          => 'datetime',
    ];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function structure()
    {
        return $this->belongsTo(WarehouseLocationStructure::class, 'structure_id');
    }

    public function targetParentLocation()
    {
        return $this->belongsTo(StorageLocation::class, 'target_parent_location_id');
    }

    public function targetLocationType()
    {
        return $this->belongsTo(LocationType::class, 'target_location_type_id');
    }

    public function generatedByUser()
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function errors()
    {
        return $this->hasMany(LocationGenerationError::class, 'generation_id')->orderBy('id');
    }

    public function storageLocations()
    {
        return $this->hasMany(StorageLocation::class, 'generation_id');
    }

    public function getProgressPercentAttribute(): int
    {
        if ($this->expected_count <= 0) {
            return $this->status === 'Completed' ? 100 : 0;
        }
        return min(100, (int) round(($this->generated_count / $this->expected_count) * 100));
    }

    public static function generateNextCode(): string
    {
        $seq = static::count() + 1;
        do {
            $code = 'GEN-' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
            $exists = static::where('generation_code', $code)->exists();
            $seq++;
        } while ($exists);

        return $code;
    }
}
