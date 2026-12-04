<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Warehouse extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'detailed_location_tracking' => 'boolean',
        'is_default'                 => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $warehouse) {
            if ($warehouse->warehouse_type_id && !$warehouse->type) {
                $wt = WarehouseType::find($warehouse->warehouse_type_id);
                if ($wt) {
                    $warehouse->type = $wt->name;
                }
            } elseif ($warehouse->type && !$warehouse->warehouse_type_id) {
                $wt = WarehouseType::where('name', $warehouse->type)->first();
                if ($wt) {
                    $warehouse->warehouse_type_id = $wt->id;
                }
            }

            if (!$warehouse->address && $warehouse->address_line_1) {
                $warehouse->address = trim($warehouse->address_line_1 . ($warehouse->address_line_2 ? ', ' . $warehouse->address_line_2 : ''));
            } elseif ($warehouse->address && !$warehouse->address_line_1) {
                $warehouse->address_line_1 = $warehouse->address;
            }

            if (!$warehouse->country) {
                $warehouse->country = 'India';
            }

            if (!$warehouse->storage_configuration_status) {
                $warehouse->storage_configuration_status = 'Not Configured';
            }
        });
    }

    public function plant()
    {
        return $this->belongsTo(Plant::class);
    }

    public function warehouseType()
    {
        return $this->belongsTo(WarehouseType::class, 'warehouse_type_id');
    }

    public function state()
    {
        return $this->belongsTo(StateMaster::class, 'state_id');
    }

    public function storageLocations()
    {
        return $this->hasMany(StorageLocation::class);
    }

    public function locationStructures()
    {
        return $this->hasMany(WarehouseLocationStructure::class, 'warehouse_id')
            ->orderByDesc('version_number')
            ->orderByDesc('id');
    }

    public function materials()
    {
        return $this->belongsToMany(Material::class, 'material_warehouse', 'warehouse_id', 'material_id')
            ->withTimestamps();
    }

    public function stockLots()
    {
        return $this->hasMany(StockLot::class);
    }

    public function configurationHistories()
    {
        return $this->hasMany(WarehouseConfigurationHistory::class, 'warehouse_id')
            ->orderByDesc('changed_at')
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

    public function supportsDetailedLocationTracking(): bool
    {
        return (bool) ($this->attributes['detailed_location_tracking'] ?? false);
    }

    public function getWarehouseTypeAttribute()
    {
        return $this->attributes['type'] ?? null;
    }

    public function setWarehouseTypeAttribute($value)
    {
        $this->attributes['type'] = $value;
    }

    public function getDisplayTypeAttribute(): string
    {
        return $this->warehouseType?->name ?? ($this->attributes['type'] ?? 'General');
    }

    public function hasInventoryTransactions(): bool
    {
        return StockLot::where('warehouse_id', $this->id)->exists()
            || StockLedger::where('warehouse_id', $this->id)->exists()
            || Grn::where('warehouse_id', $this->id)->exists()
            || StockTransfer::where('from_warehouse_id', $this->id)->orWhere('to_warehouse_id', $this->id)->exists()
            || StockAdjustment::where('warehouse_id', $this->id)->exists();
    }

    public function hasActivePhysicalStock(): bool
    {
        return StockLot::query()
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
            ->where('stock_lots.warehouse_id', $this->id)
            ->where(function ($q) {
                $q->whereNull('stock_lots.material_id')
                  ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
            })
            ->where(function ($q) {
                $q->where('stock_lots.available_qty', '>', 0)
                  ->orWhere('stock_lots.reserved_qty', '>', 0);
            })
            ->exists();
    }

    /**
     * Checks whether detailed location tracking can be safely disabled.
     * Blocked when posted location stock exists, active storage locations exist,
     * or inventory transactions reference storage locations for this warehouse.
     */
    public function detailedTrackingDisableBlockers(): array
    {
        $blockers = [];

        $locStockExists = StockLot::where('warehouse_id', $this->id)
            ->whereNotNull('storage_location_id')
            ->where(function ($q) {
                $q->where('available_qty', '>', 0)->orWhere('reserved_qty', '>', 0);
            })
            ->exists();
        if ($locStockExists) {
            $blockers[] = 'Active inventory balances exist at detailed storage location level.';
        }

        $activeLocCount = $this->storageLocations()->where('status', 'Active')->count();
        if ($activeLocCount > 0) {
            $blockers[] = "{$activeLocCount} active storage location(s) exist for this warehouse.";
        }

        $ledgerLocExists = StockLedger::where('warehouse_id', $this->id)
            ->whereNotNull('storage_location_id')
            ->exists();
        if ($ledgerLocExists) {
            $blockers[] = 'Inventory transactions reference storage locations in this warehouse.';
        }

        return $blockers;
    }

    /**
     * Provisional references from Draft Material Initial Stock setup.
     * Must NOT count as physical stock or block warehouse deactivation as inventory.
     */
    public function getPendingDraftMaterialReferences()
    {
        return MaterialInitialStockDetail::query()
            ->join('material_initial_stocks', 'material_initial_stocks.id', '=', 'material_initial_stock_details.initial_stock_id')
            ->join('materials', 'materials.id', '=', 'material_initial_stocks.material_id')
            ->where('material_initial_stock_details.warehouse_id', $this->id)
            ->where('materials.material_status', Material::STATUS_DRAFT)
            ->whereNull('materials.deleted_at')
            ->select([
                'materials.id as material_id',
                'materials.material_code',
                'materials.name as material_name',
                'material_initial_stock_details.lot_number',
                'material_initial_stock_details.quantity',
                'material_initial_stock_details.storage_location_id',
            ])
            ->get();
    }

    /**
     * Strict deactivation dependency checks (posted inventory, open GRNs, active locations).
     * Intentionally ignores Draft Material provisional references.
     */
    public function deactivationBlockers(): array
    {
        $blockers = [];

        if ($this->hasActivePhysicalStock()) {
            $blockers[] = 'Active physical or reserved stock lots exist in this warehouse.';
        }

        $activeLocs = $this->storageLocations()->where('status', 'Active')->count();
        if ($activeLocs > 0) {
            $blockers[] = "{$activeLocs} active storage location(s) must be deactivated first.";
        }

        $openGrns = Grn::where('warehouse_id', $this->id)
            ->whereIn('status', ['Draft', 'Pending', 'QC Pending'])
            ->count();
        if ($openGrns > 0) {
            $blockers[] = "{$openGrns} open GRN transaction(s) reference this warehouse.";
        }

        return $blockers;
    }

    /**
     * Aggregated posted inventory summary (explicitly excludes Draft Materials).
     */
    public function inventorySummary(): array
    {
        $lots = StockLot::query()
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
            ->where('stock_lots.warehouse_id', $this->id)
            ->where(function ($q) {
                $q->whereNull('stock_lots.material_id')
                  ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
            })
            ->select([
                'stock_lots.id',
                'stock_lots.material_id',
                'stock_lots.product_id',
                'stock_lots.available_qty',
                'stock_lots.reserved_qty',
                'stock_lots.qc_status',
                'stock_lots.expiry_date',
                'stock_lots.status',
            ])
            ->get();

        $activeLots = $lots->filter(fn ($l) => ($l->available_qty + $l->reserved_qty) > 0);
        $distinctMaterials = $activeLots
            ->map(fn ($l) => $l->material_id ? 'M-' . $l->material_id : 'P-' . $l->product_id)
            ->filter()
            ->unique()
            ->count();

        $totalAvailable = (float) $activeLots->sum('available_qty');
        $totalReserved  = (float) $activeLots->sum('reserved_qty');
        $today = now()->toDateString();

        return [
            'total_materials'      => $distinctMaterials,
            'total_active_lots'    => $activeLots->count(),
            'total_physical_stock' => round($totalAvailable + $totalReserved, 4),
            'total_reserved_stock' => round($totalReserved, 4),
            'total_available_stock'=> round($totalAvailable, 4),
            'qc_pending_stock'     => round((float) $activeLots->where('qc_status', 'Pending')->sum(fn ($l) => $l->available_qty + $l->reserved_qty), 4)
                                    + round((float) $activeLots->where('qc_status', 'QC Pending')->sum(fn ($l) => $l->available_qty + $l->reserved_qty), 4),
            'qc_hold_stock'        => round((float) $activeLots->whereIn('qc_status', ['Hold', 'QC Hold', 'Rejected'])->sum(fn ($l) => $l->available_qty + $l->reserved_qty), 4),
            'expired_stock'        => round((float) $activeLots->filter(fn ($l) => $l->expiry_date && $l->expiry_date < $today)->sum(fn ($l) => $l->available_qty + $l->reserved_qty), 4),
        ];
    }

    public static function codePrefixForType(?string $typeName = null): string
    {
        $prefixMap = [
            'Raw Material'   => 'RM',
            'Chemical'       => 'CH',
            'Solvent'        => 'SL',
            'WIP'            => 'WIP',
            'Finished Goods' => 'FG',
            'Packaging'      => 'PK',
            'By-product'     => 'BP',
            'Recovery'       => 'RC',
            'Waste'          => 'WS',
            'Rejected'       => 'RJ',
            'General'        => 'GN',
            'Other'          => 'OT',
        ];

        $trimmed = trim((string) $typeName);
        if (isset($prefixMap[$trimmed])) {
            return $prefixMap[$trimmed];
        }

        return strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $trimmed), 0, 2) ?: 'WH');
    }

    public static function generateNextCode(?string $typeName = null): string
    {
        $sub = static::codePrefixForType($typeName);
        $seq = static::withTrashed()->count() + 1;
        do {
            $code = 'WH-' . $sub . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $exists = static::withTrashed()->where('code', $code)->exists();
            $seq++;
        } while ($exists);

        return $code;
    }

    /**
     * Resolve selected warehouse IDs from either multi-select `warehouse_ids[]` or single `warehouse_id`.
     *
     * @return array<int, int>
     */
    public static function resolveSelectedFilterIds(Request $request): array
    {
        $ids = [];
        if ($request->filled('warehouse_ids')) {
            $raw = is_array($request->input('warehouse_ids'))
                ? $request->input('warehouse_ids')
                : explode(',', (string) $request->input('warehouse_ids'));
            foreach ($raw as $id) {
                if (is_numeric($id) && (int) $id > 0) {
                    $ids[] = (int) $id;
                }
            }
        }
        if (empty($ids) && $request->filled('warehouse_id')) {
            $wid = $request->input('warehouse_id');
            if (is_numeric($wid) && (int) $wid > 0) {
                $ids[] = (int) $wid;
            }
        }

        return array_values(array_unique($ids));
    }
}
