<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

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
        'gst_rate',
        'part_number',
        'rack_number',
        'alternate_uom_id',
        'conversion_factor',
        'batch_tracking',
        'shelf_life',
        'manufacturing_date_required',
        'expiry_date_required',
        'storage_instructions',
        'qc_required',
        'min_stock',
        'is_saleable',
        'status',
    ];

    protected $casts = [
        'batch_tracking' => 'boolean',
        'manufacturing_date_required' => 'boolean',
        'expiry_date_required' => 'boolean',
        'qc_required' => 'boolean',
        'is_saleable' => 'boolean',
        'conversion_factor' => 'decimal:4',
        'min_stock' => 'decimal:4',
        'purchase_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'gst_rate' => 'decimal:2',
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
}
