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
            ->selectRaw('COALESCE(SUM(CASE WHEN stock_lots.available_qty > 0 OR stock_lots.reserved_qty > 0 THEN stock_lots.available_qty + stock_lots.reserved_qty WHEN stock_lots.status = \'Active\' AND stock_lots.qc_status IN (\'QC Hold\', \'QC Pending\', \'Pending\') AND stock_lots.received_qty > stock_lots.consumed_qty THEN stock_lots.received_qty - stock_lots.consumed_qty ELSE 0 END), 0) as total_qty')
            ->value('total_qty');
    }

    public function inventoryStatusLabel(?float $stockQty = null): string
    {
        if (!$this->is_inventory_storage) {
            return 'Not Applicable';
        }

        $qty = $stockQty !== null ? $stockQty : $this->activeStockBalance();
        if ($qty <= 0) {
            return 'Empty';
        }

        if ($this->capacity !== null && (float) $this->capacity > 0) {
            return $qty >= (float) $this->capacity ? 'Full' : 'Partially Occupied';
        }

        return 'Occupied';
    }

    public function occupancySummary(): array
    {
        if (!$this->is_inventory_storage) {
            return ['status' => 'Not Applicable', 'qty' => 0.0, 'lot_count' => 0, 'percentage' => null];
        }

        $lots = $this->stockLots()
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
            ->where(function ($q) {
                $q->whereNull('stock_lots.material_id')
                  ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
            })
            ->where(function ($q) {
                $q->where('stock_lots.available_qty', '>', 0)
                  ->orWhere('stock_lots.reserved_qty', '>', 0)
                  ->orWhere(function ($qc) {
                      $qc->where('stock_lots.status', 'Active')
                          ->whereIn('stock_lots.qc_status', ['QC Hold', 'QC Pending', 'Pending'])
                          ->whereRaw('stock_lots.received_qty > stock_lots.consumed_qty');
                  });
            })
            ->select(['stock_lots.available_qty', 'stock_lots.reserved_qty', 'stock_lots.received_qty', 'stock_lots.consumed_qty', 'stock_lots.qc_status', 'stock_lots.status'])
            ->get();

        $qty = (float) $lots->sum(function ($l) {
            $availRes = (float) $l->available_qty + (float) $l->reserved_qty;
            if ($availRes > 0) {
                return $availRes;
            }
            return max(0.0, (float) $l->received_qty - (float) $l->consumed_qty);
        });
        $cnt = $lots->count();
        $status = $this->inventoryStatusLabel($qty);
        $percentage = ($this->capacity !== null && (float) $this->capacity > 0)
            ? round(($qty / (float) $this->capacity) * 100, 1)
            : null;

        return ['status' => $status, 'qty' => round($qty, 4), 'lot_count' => $cnt, 'percentage' => $percentage];
    }

    public function deactivationBlockers(bool $ignoreChildren = false): array
    {
        $blockers = [];

        if ($this->activeStockBalance() > 0) {
            $blockers[] = "Location '{$this->location_code}' currently holds inventory stock.";
        }

        $activeReservations = InventoryReservation::where('storage_location_id', $this->id)
            ->whereIn('status', ['Active', 'Partially Consumed'])
            ->whereRaw('(reserved_quantity - consumed_quantity - released_quantity) > 0')
            ->count();
        if ($activeReservations > 0) {
            $blockers[] = "{$activeReservations} active inventory reservation(s) reference '{$this->location_code}'.";
        }

        $openTransfers = StockTransfer::where(function ($q) {
            $q->where('from_storage_location_id', $this->id)
              ->orWhere('to_storage_location_id', $this->id);
        })
            ->whereNotIn('status', ['Posted', 'Completed', 'Cancelled'])
            ->count();
        if ($openTransfers > 0) {
            $blockers[] = "{$openTransfers} open stock transfer(s) reference '{$this->location_code}'.";
        }

        if (!$ignoreChildren) {
            $activeChildren = $this->children()->where('status', 'Active')->count();
            if ($activeChildren > 0) {
                $blockers[] = "{$activeChildren} active child location(s) exist under '{$this->location_code}'. Deactivate children first or choose descendant deactivation.";
            }
        }

        return $blockers;
    }

    public function hasPendingDependencies(): bool
    {
        return !empty($this->deactivationBlockers(false));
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
        if ($this->is_inventory_storage && $this->locationType && !$this->locationType->allow_inventory_storage) {
            $blockers[] = "Inventory storage is not permitted by Location Type '{$this->locationType->name}'.";
        }

        return $blockers;
    }
}
