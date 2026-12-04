<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Material extends Model
{
    use SoftDeletes;
    protected $guarded = [];

    protected $casts = [
        'purchase_applicable'               => 'boolean',
        'production_consumption_applicable' => 'boolean',
        'production_output_applicable'      => 'boolean',
        'inventory_applicable'              => 'boolean',
        'sales_applicable'                  => 'boolean',
        'reusable_recoverable'              => 'boolean',
        'lot_tracking'                      => 'boolean',
        'qc_required'                       => 'boolean',
        'is_hazardous'                      => 'boolean',
        'shelf_life_applicable'             => 'boolean',
        'shelf_life'                        => 'integer',
        'shelf_life_days'                   => 'integer',
        'gst_applicable'                    => 'boolean',
        'gst_rate'                          => 'decimal:2',
        'cess_applicable'                   => 'boolean',
        'cess_rate'                         => 'decimal:2',
        'gst_effective_from'                => 'date',
        'conversion_factor'                 => 'decimal:4',
        'min_stock'                         => 'decimal:4',
        'reorder_level'                     => 'decimal:4',
        'max_stock_level'                   => 'decimal:4',
        'initial_stock_available'           => 'boolean',
        'initial_stock_posted'              => 'boolean',
        'initial_stock_posted_at'           => 'datetime',
        'finalized_at'                      => 'datetime',
    ];

    public const STATUS_DRAFT = 'Draft';
    public const STATUS_FINALIZED = 'Finalized';
    public const STATUS_INACTIVE = 'Inactive';

    public const QC_STATUSES = [
        'QC Pending',
        'QC Hold',
        'QC Approved',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $material) {
            if (!$material->category_id) {
                return;
            }
            $category = $material->relationLoaded('category')
                ? $material->category
                : MaterialCategory::find($material->category_id);

            if (!$category) {
                return;
            }

            $attrs = $material->getAttributes();
            $flags = [
                'purchase_applicable',
                'production_consumption_applicable',
                'production_output_applicable',
                'inventory_applicable',
                'sales_applicable',
                'qc_required',
            ];
            foreach ($flags as $flag) {
                if (!array_key_exists($flag, $attrs) || $attrs[$flag] === null) {
                    $material->setAttribute($flag, (bool) $category->{$flag});
                }
            }
        });
    }

    public function category()
    {
        return $this->belongsTo(MaterialCategory::class, 'category_id');
    }

    public function baseUom()
    {
        return $this->belongsTo(Uom::class, 'base_uom_id');
    }

    public function uom()
    {
        return $this->baseUom();
    }

    public function alternateUom()
    {
        return $this->belongsTo(Uom::class, 'alternate_uom_id');
    }

    public function stockLots()
    {
        return $this->hasMany(StockLot::class);
    }

    public function purchaseOrderItems()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function grnItems()
    {
        return $this->hasMany(GrnItem::class);
    }

    public function recipeMaterials()
    {
        return $this->hasMany(RecipeMaterial::class);
    }

    public function initialStock()
    {
        return $this->hasOne(MaterialInitialStock::class, 'material_id');
    }

    public function warehouses()
    {
        return $this->belongsToMany(Warehouse::class, 'material_warehouse', 'material_id', 'warehouse_id')
            ->withTimestamps();
    }

    public function auditLogs()
    {
        return $this->hasMany(MaterialAuditLog::class, 'material_id')->orderByDesc('performed_at')->orderByDesc('id');
    }

    public function finalizedByUser()
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isDraft(): bool
    {
        return ($this->material_status ?? self::STATUS_FINALIZED) === self::STATUS_DRAFT;
    }

    public function isFinalized(): bool
    {
        return ($this->material_status ?? self::STATUS_FINALIZED) === self::STATUS_FINALIZED;
    }

    public function isInactive(): bool
    {
        return ($this->material_status ?? self::STATUS_FINALIZED) === self::STATUS_INACTIVE || $this->status === 'Inactive';
    }

    public function scopeFinalized($query)
    {
        return $query->whereRaw("COALESCE(material_status, 'Finalized') = ?", [self::STATUS_FINALIZED]);
    }

    public function effectiveGstRate(): float
    {
        if (!$this->gst_applicable) {
            return 0.0;
        }
        return (float) ($this->gst_rate ?? 0);
    }

    public function hasOperationalDependencies(): bool
    {
        return $this->stockLots()->exists()
            || $this->purchaseOrderItems()->exists()
            || $this->grnItems()->exists()
            || $this->recipeMaterials()->exists()
            || StockLedger::where('material_id', $this->id)->exists();
    }

    public function getStorageConditionsAttribute()
    {
        return $this->attributes['storage_condition'] ?? null;
    }

    public function setStorageConditionsAttribute($value)
    {
        $this->attributes['storage_condition'] = $value;
    }
}
