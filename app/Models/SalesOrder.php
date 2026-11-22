<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesOrder extends Model
{
    protected $guarded = [];

    protected $casts = [
        'order_date' => 'date',
        'delivery_date' => 'date',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'taxable_amount' => 'decimal:2',
        'cgst_amount' => 'decimal:2',
        'sgst_amount' => 'decimal:2',
        'igst_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'tax_snapshot' => 'array',
    ];

    public function companyGstRegistration()
    {
        return $this->belongsTo(CompanyGstRegistration::class, 'company_gst_registration_id');
    }

    public function partyGstRegistration()
    {
        return $this->belongsTo(CustomerGstRegistration::class, 'party_gst_registration_id');
    }

    public function placeOfSupplyState()
    {
        return $this->belongsTo(StateMaster::class, 'place_of_supply_state_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items()
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    public function dispatches()
    {
        return $this->hasMany(Dispatch::class);
    }

    public function invoices()
    {
        return $this->hasMany(SalesInvoice::class);
    }

    public function getOrderNumberAttribute()
    {
        return $this->attributes['so_number'] ?? null;
    }

    public function getGrandTotalAttribute()
    {
        return $this->attributes['total_amount'] ?? 0;
    }

    public function getTaxAmountAttribute(): float
    {
        return (float) ($this->attributes['cgst_amount'] ?? 0)
            + (float) ($this->attributes['sgst_amount'] ?? 0)
            + (float) ($this->attributes['igst_amount'] ?? 0);
    }
}
