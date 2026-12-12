<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;
    protected $guarded = [];

    protected $casts = [
        'credit_limit' => 'decimal:2',
        'opening_balance' => 'decimal:2',
        'gst_registered' => 'boolean',
        'payment_terms_days' => 'integer',
    ];

    public function stateMaster()
    {
        return $this->belongsTo(StateMaster::class, 'state_id');
    }

    public function gstRegistrations()
    {
        return $this->hasMany(CustomerGstRegistration::class, 'customer_id')
            ->orderByDesc('is_default')
            ->orderBy('id');
    }

    public function defaultGstRegistration()
    {
        return $this->hasOne(CustomerGstRegistration::class, 'customer_id')
            ->where('status', 'Active')
            ->orderByDesc('is_default')
            ->orderBy('id');
    }

    public function getCustomerCodeAttribute()
    {
        return $this->attributes['code'] ?? null;
    }

    public function setCustomerCodeAttribute($value)
    {
        $this->attributes['code'] = $value;
    }

    public function salesOrders()
    {
        return $this->hasMany(SalesOrder::class);
    }

    public function salesInvoices()
    {
        return $this->hasMany(SalesInvoice::class);
    }

    public function invoices()
    {
        return $this->hasMany(SalesInvoice::class);
    }

    public function receipts()
    {
        return $this->hasMany(CustomerReceipt::class);
    }
}
