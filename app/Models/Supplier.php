<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'supplier_code',
        'name',
        'contact_person',
        'mobile',
        'email',
        'address',
        'address_line',
        'state',
        'city',
        'pincode',
        'landmark',
        'gstin',
        'pan',
        'opening_balance',
        'remarks',
        'payment_terms',
        'payment_terms_days',
        'bank_details',
        'bank_name',
        'account_no',
        'ifsc_code',
        'micr_code',
        'branch_name',
        'branch_city',
        'account_type',
        'supplied_material_categories',
        'status',
    ];

    protected $casts = [
        'supplied_material_categories' => 'array',
        'opening_balance' => 'decimal:2',
    ];

    public function getSupplierCodeAttribute()
    {
        return $this->attributes['code'] ?? null;
    }

    public function setSupplierCodeAttribute($value)
    {
        $this->attributes['code'] = $value;
    }

    public function getAddressLineAttribute()
    {
        return $this->attributes['address'] ?? null;
    }

    public function setAddressLineAttribute($value)
    {
        $this->attributes['address'] = $value;
    }

    public function getPaymentTermsDaysAttribute()
    {
        return $this->attributes['payment_terms'] ?? null;
    }

    public function setPaymentTermsDaysAttribute($value)
    {
        $this->attributes['payment_terms'] = $value;
    }

    public function items()
    {
        return $this->hasMany(SupplierItem::class);
    }

    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function grns()
    {
        return $this->hasMany(Grn::class);
    }

    public function purchaseInvoices()
    {
        return $this->hasMany(PurchaseInvoice::class);
    }

    public function payments()
    {
        return $this->hasMany(SupplierPayment::class);
    }
}
