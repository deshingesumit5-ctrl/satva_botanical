<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryTransactionDetail extends Model
{
    protected $table = 'inventory_transaction_details';
    protected $guarded = [];

    protected $casts = [
        'inward_quantity'  => 'decimal:4',
        'outward_quantity' => 'decimal:4',
    ];

    public function transaction()
    {
        return $this->belongsTo(InventoryTransaction::class, 'inventory_transaction_id');
    }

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
}
