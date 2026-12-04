<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WarehouseLocationStructure extends Model
{
    protected $table = 'warehouse_location_structures';

    protected $guarded = [];

    protected $casts = [
        'version_number'          => 'integer',
        'total_levels'            => 'integer',
        'expected_location_count' => 'integer',
        'effective_from'          => 'date',
        'confirmed_at'            => 'datetime',
        'activated_at'            => 'datetime',
    ];

    public const STATUS_DRAFT     = 'Draft';
    public const STATUS_CONFIRMED = 'Confirmed';
    public const STATUS_ACTIVE    = 'Active';
    public const STATUS_INACTIVE  = 'Inactive';

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function details()
    {
        return $this->hasMany(WarehouseLocationStructureDetail::class, 'structure_id')
            ->orderBy('hierarchy_sequence')
            ->orderBy('id');
    }

    public function activeDetails()
    {
        return $this->hasMany(WarehouseLocationStructureDetail::class, 'structure_id')
            ->where('status', 'Active')
            ->orderBy('hierarchy_sequence')
            ->orderBy('id');
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmedByUser()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function activatedByUser()
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function storageLocations()
    {
        return $this->hasMany(StorageLocation::class, 'structure_id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function generatedLocationsCount(): int
    {
        if (!Schema::hasColumn('storage_locations', 'structure_id')) {
            return 0;
        }
        return DB::table('storage_locations')
            ->whereNull('deleted_at')
            ->where('structure_id', $this->id)
            ->count();
    }
}
