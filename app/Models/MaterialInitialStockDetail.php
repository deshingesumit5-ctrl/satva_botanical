<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialInitialStockDetail extends Model
{
    protected $table = 'material_initial_stock_details';
    protected $guarded = [];

    protected $casts = [
        'lot_creation_date'  => 'date',
        'manufacturing_date' => 'date',
        'expiry_date'        => 'date',
        'quantity'           => 'decimal:4',
    ];

    public function initialStock()
    {
        return $this->belongsTo(MaterialInitialStock::class, 'initial_stock_id');
    }

    public function lot()
    {
        return $this->belongsTo(StockLot::class, 'lot_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function storageLocation()
    {
        return $this->belongsTo(StorageLocation::class, 'storage_location_id');
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class, 'uom_id');
    }
}
