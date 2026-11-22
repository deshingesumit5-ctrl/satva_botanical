<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class StorageLocation extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'is_inventory_storage' => 'boolean',
        'capacity'             => 'decimal:4',
        'deactivated_at'       => 'datetime',
    ];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function locationType()
    {
        return $this->belongsTo(LocationType::class, 'location_type_id');
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_location_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_location_id')->orderBy('location_code');
    }

    public function structure()
    {
        return $this->belongsTo(WarehouseLocationStructure::class, 'structure_id');
    }

    public function generationLog()
    {
        return $this->belongsTo(LocationGenerationLog::class, 'generation_id');
    }

    public function capacityUom()
    {
        return $this->belongsTo(Uom::class, 'capacity_uom_id');
    }

    public function stockLots()
    {
        return $this->hasMany(StockLot::class);
    }

    public function audits()
    {
        return $this->hasMany(StorageLocationAudit::class, 'storage_location_id')
            ->orderByDesc('modified_at')
            ->orderByDesc('id');
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'Active');
    }

    public function scopeInventoryEligible($query)
    {
        return $query->where('status', 'Active')->where('is_inventory_storage', true);
    }

    public function getCodeAttribute()
    {
        return $this->attributes['location_code'] ?? null;
    }

    public function setCodeAttribute($value)
    {
        $this->attributes['location_code'] = $value;
    }

    public function getZoneAttribute()
    {
        return trim(($this->rack_no ?? '') . ' ' . ($this->bin_no ?? '')) ?: ($this->hierarchy_path ?? null);
    }

    public function getFullHierarchyAttribute(): string
    {
        return $this->hierarchy_path ?: $this->location_code;
    }

    public function activeStockBalance(): float
    {
        return (float) $this->stockLots()
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
            ->where(function ($q) {
                $q->whereNull('stock_lots.material_id')
                  ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
            })
            ->selectRaw('COALESCE(SUM(stock_lots.available_qty + stock_lots.reserved_qty), 0) as total_qty')
            ->value('total_qty');
    }

    public function occupancySummary(): array
    {
        if (!$this->is_inventory_storage) {
            return ['status' => 'Not Applicable', 'qty' => 0.0, 'lot_count' => 0];
        }

        $lots = $this->stockLots()
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
            ->where(function ($q) {
                $q->whereNull('stock_lots.material_id')
                  ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
            })
            ->where(function ($q) {
                $q->where('stock_lots.available_qty', '>', 0)
                  ->orWhere('stock_lots.reserved_qty', '>', 0);
            })
            ->select(['stock_lots.available_qty', 'stock_lots.reserved_qty'])
            ->get();

        $qty = (float) $lots->sum(fn ($l) => (float) $l->available_qty + (float) $l->reserved_qty);
        $cnt = $lots->count();

        if ($qty <= 0) {
            $status = 'Empty';
        } elseif ($this->capacity && (float) $this->capacity > 0) {
            $status = $qty >= (float) $this->capacity ? 'Full' : 'Partially Occupied';
        } else {
            $status = 'Occupied';
        }

        return ['status' => $status, 'qty' => round($qty, 4), 'lot_count' => $cnt];
    }

    public function deactivationBlockers(bool $ignoreChildren = false): array
    {
        $blockers = [];

        if ($this->activeStockBalance() > 0) {
            $blockers[] = "Location '{$this->location_code}' currently holds inventory stock.";
        }

        if (!$ignoreChildren) {
            $activeChildren = $this->children()->where('status', 'Active')->count();
            if ($activeChildren > 0) {
                $blockers[] = "{$activeChildren} active child location(s) exist under '{$this->location_code}'. Deactivate children first or choose descendant deactivation.";
            }
        }

        return $blockers;
    }

    public function activationBlockers(): array
    {
        $blockers = [];

        if ($this->warehouse && $this->warehouse->status !== 'Active') {
            $blockers[] = 'Parent Warehouse is Inactive.';
        }
        if ($this->parent && $this->parent->status !== 'Active') {
            $blockers[] = "Parent Location '{$this->parent->location_code}' is Inactive.";
        }
        if ($this->locationType && $this->locationType->status !== 'Active') {
            $blockers[] = "Location Type '{$this->locationType->name}' is Inactive.";
        }

        return $blockers;
    }
}
