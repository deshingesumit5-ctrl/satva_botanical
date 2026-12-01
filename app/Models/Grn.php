<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Grn extends Model
{
    protected $guarded = [];

    protected $casts = [
        'receipt_date' => 'date',
        'invoice_date' => 'date',
    ];

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function plant()
    {
        return $this->belongsTo(Plant::class, 'plant_id')->withDefault(['name' => 'Main Extraction Plant']);
    }

    public function receivedByUser()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function items()
    {
        return $this->hasMany(GrnItem::class);
    }

    public function stockLots()
    {
        return $this->hasMany(StockLot::class, 'grn_id');
    }

    public function getGrnDateAttribute()
    {
        return $this->attributes['receipt_date'] ?? null;
    }

    public function setGrnDateAttribute($value)
    {
        $this->attributes['receipt_date'] = $value;
    }

    public function getVehicleNumberAttribute()
    {
        if (!empty($this->attributes['vehicle_number'])) {
            return $this->attributes['vehicle_number'];
        }

        $remarks = (string) ($this->attributes['remarks'] ?? '');
        if (preg_match('/(?:^|\|\s*)Vehicle:\s*([^|]+)/i', $remarks, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }

    public function getGatePassNumberAttribute()
    {
        if (!empty($this->attributes['gate_pass_number'])) {
            return $this->attributes['gate_pass_number'];
        }

        $remarks = (string) ($this->attributes['remarks'] ?? '');
        if (preg_match('/(?:^|\|\s*)Gate Pass:\s*([^|]+)/i', $remarks, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }

    public function getCleanRemarksAttribute(): ?string
    {
        $remarks = (string) ($this->attributes['remarks'] ?? '');
        if ($remarks === '') {
            return null;
        }

        $parts = array_filter(array_map('trim', explode('|', $remarks)), function ($part) {
            return $part !== ''
                && !preg_match('/^Vehicle:\s*/i', $part)
                && !preg_match('/^Gate Pass:\s*/i', $part);
        });

        return $parts ? implode(' | ', $parts) : null;
    }
}
