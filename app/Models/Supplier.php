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
        'display_name',
        'supplier_type',
        'business_type',
        'contact_person',
        'designation',
        'mobile',
        'alternate_mobile',
        'email',
        'alternate_email',
        'website',
        'address',
        'address_line',
        'state',
        'state_id',
        'city',
        'pincode',
        'landmark',
        'gstin',
        'gst_registered',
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
        'supplier_status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'supplied_material_categories' => 'array',
        'opening_balance' => 'decimal:2',
        'gst_registered' => 'boolean',
    ];

    public function stateMaster()
    {
        return $this->belongsTo(StateMaster::class, 'state_id');
    }

    public function gstRegistrations()
    {
        return $this->hasMany(SupplierGstRegistration::class, 'supplier_id')
            ->orderByDesc('is_default')
            ->orderBy('id');
    }

    public function defaultGstRegistration()
    {
        return $this->hasOne(SupplierGstRegistration::class, 'supplier_id')
            ->where('status', 'Active')
            ->orderByDesc('is_default')
            ->orderBy('id');
    }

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

    public function addresses()
    {
        return $this->hasMany(SupplierAddress::class, 'supplier_id')->orderBy('id');
    }

    public function registeredAddress()
    {
        return $this->hasOne(SupplierAddress::class, 'supplier_id')->where('address_type', 'Registered')->latestOfMany('id');
    }

    public function communicationAddress()
    {
        return $this->hasOne(SupplierAddress::class, 'supplier_id')->where('address_type', 'Communication')->latestOfMany('id');
    }

    public function additionalAddresses()
    {
        return $this->hasMany(SupplierAddress::class, 'supplier_id')->where('address_type', 'Additional')->orderBy('id');
    }

    public function bankDetails()
    {
        return $this->hasMany(SupplierBankDetail::class, 'supplier_id')->orderByDesc('is_default')->orderBy('id');
    }

    public function defaultBankDetail()
    {
        return $this->hasOne(SupplierBankDetail::class, 'supplier_id')->where('status', 'Active')->orderByDesc('is_default')->orderBy('id');
    }

    public function commercialTerms()
    {
        return $this->hasMany(SupplierCommercialTerm::class, 'supplier_id')->orderByDesc('id');
    }

    public function activeCommercialTerm()
    {
        return $this->hasOne(SupplierCommercialTerm::class, 'supplier_id')->where('status', 'Active')->latestOfMany('id');
    }

    public function documents()
    {
        return $this->hasMany(SupplierDocument::class, 'supplier_id')->orderByDesc('id');
    }

    public function approvalHistories()
    {
        return $this->hasMany(SupplierApprovalHistory::class, 'supplier_id')->orderByDesc('action_at')->orderByDesc('id');
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getEffectiveStatusAttribute(): string
    {
        return $this->supplier_status ?: ($this->status ?: 'Active');
    }
}
