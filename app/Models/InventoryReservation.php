<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryReservation extends Model
{
    protected $table = 'inventory_reservations';
    protected $guarded = [];

    protected $casts = [
        'reserved_quantity' => 'decimal:4',
        'consumed_quantity' => 'decimal:4',
        'released_quantity' => 'decimal:4',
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

    public function getRemainingReservedAttribute(): float
    {
        return max(0.0, round((float) $this->reserved_quantity - (float) $this->consumed_quantity - (float) $this->released_quantity, 4));
    }

    public static function generateNextCode(): string
    {
        $seq = static::count() + 1;
        do {
            $code = 'RSV-' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
            $exists = static::where('reservation_code', $code)->exists();
            $seq++;
        } while ($exists);

        return $code;
    }
}
