<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    public const SHELF_LIFE_UNITS = ['Days', 'Months', 'Years'];

    public const OPENING_QC_STATUSES = [
        'QC Approved',
        'Released',
        'QC Pending',
        'QC Hold',
    ];

    protected $fillable = [
        'product_code',
        'name',
        'product_category_id',
        'product_type',
        'description',
        'hsn_code',
        'base_uom_id',
        'purchase_price',
        'selling_price',
        'gst_applicable',
        'gst_rate',
        'cess_applicable',
        'cess_rate',
        'part_number',
        'rack_number',
        'default_warehouse_id',
        'default_storage_location_id',
        'alternate_uom_id',
        'conversion_factor',
        'batch_tracking',
        'shelf_life_applicable',
        'shelf_life',
        'shelf_life_unit',
        'manufacturing_date_required',
        'expiry_date_required',
        'storage_instructions',
        'remarks',
        'qc_required',
        'min_stock',
        'moq',
        'is_saleable',
        'status',
    ];

    protected $casts = [
        'batch_tracking' => 'boolean',
        'shelf_life_applicable' => 'boolean',
        'shelf_life' => 'integer',
        'manufacturing_date_required' => 'boolean',
        'expiry_date_required' => 'boolean',
        'qc_required' => 'boolean',
        'is_saleable' => 'boolean',
        'gst_applicable' => 'boolean',
        'cess_applicable' => 'boolean',
        'conversion_factor' => 'decimal:4',
        'min_stock' => 'decimal:4',
        'moq' => 'decimal:4',
        'purchase_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'gst_rate' => 'decimal:2',
        'cess_rate' => 'decimal:2',
    ];

    /**
     * Supported Material Type values for Product Master.
     *
     * @return array<int, string>
     */
    public static function materialTypes(): array
    {
        return [
            'Raw Material',
            'Semi-Finished Product',
            'WIP',
            'Finished Goods',
            'Recovered Material',
            'By-product',
            'Spent Material',
            'Waste Material',
        ];
    }

    /**
     * Resolve default warehouse type from a product's Material Type.
     */
    public static function resolveWarehouseType(?string $materialType): ?string
    {
        return match ($materialType) {
            'Raw Material' => 'Raw Material',
            'Semi-Finished Product', 'WIP' => 'WIP',
            'Finished Goods', 'Standard' => 'Finished Goods',
            'Recovered Material' => 'Recovery',
            'By-product', 'Spent Material', 'Waste Material' => 'Waste',
            default => null,
        };
    }

    public function category()
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function baseUom()
    {
        return $this->belongsTo(Uom::class, 'base_uom_id');
    }

    public function alternateUom()
    {
        return $this->belongsTo(Uom::class, 'alternate_uom_id');
    }

    public function recipes()
    {
        return $this->hasMany(Recipe::class);
    }

    public function batches()
    {
        return $this->hasMany(Batch::class);
    }

    public function salesOrderItems()
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    public function stockLots()
    {
        return $this->hasMany(StockLot::class);
    }

    public function defaultWarehouse()
    {
        return $this->belongsTo(Warehouse::class, 'default_warehouse_id');
    }

    public function defaultStorageLocation()
    {
        return $this->belongsTo(StorageLocation::class, 'default_storage_location_id');
    }

    /**
     * Convert the configured shelf life into approximate days across Days, Months, and Years.
     */
    public function shelfLifeDays(): ?int
    {
        if (!$this->shelf_life_applicable || !$this->shelf_life || (int) $this->shelf_life <= 0) {
            return null;
        }

        $value = (int) $this->shelf_life;
        return match ($this->shelf_life_unit ?: 'Months') {
            'Days'  => $value,
            'Years' => $value * 365,
            default => $value * 30,
        };
    }

    /**
     * Calculate expiry date from a manufacturing date using shelf life value and unit.
     */
    public function calculateExpiryDate(mixed $fromDate): ?Carbon
    {
        if (!$fromDate || !$this->shelf_life_applicable || !$this->shelf_life || (int) $this->shelf_life <= 0) {
            return null;
        }

        $date = Carbon::parse($fromDate)->copy();
        $value = (int) $this->shelf_life;

        return match ($this->shelf_life_unit ?: 'Months') {
            'Days'  => $date->addDays($value),
            'Years' => $date->addYearsNoOverflow($value),
            default => $date->addMonthsNoOverflow($value),
        };
    }
}
