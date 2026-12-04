<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryLocationBalance extends Model
{
    protected $table = 'inventory_location_balances';
    protected $guarded = [];

    protected $casts = [
        'physical_quantity'  => 'decimal:4',
        'reserved_quantity'  => 'decimal:4',
        'available_quantity' => 'decimal:4',
    ];

    public function material()
    {
        return $this->belongsTo(Material::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function stockLot()
    {
        return $this->belongsTo(StockLot::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function storageLocation()
    {
        return $this->belongsTo(StorageLocation::class);
    }

    public function lastTransaction()
    {
        return $this->belongsTo(InventoryTransaction::class, 'last_transaction_id');
    }
}
