<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierCommercialTerm extends Model
{
    protected $table = 'supplier_commercial_terms';
    protected $guarded = [];

    protected $casts = [
        'advance_payment_applicable' => 'boolean',
        'credit_limit'               => 'decimal:2',
        'advance_percentage'         => 'decimal:2',
        'minimum_order_value'        => 'decimal:2',
        'effective_from'             => 'date',
        'effective_to'               => 'date',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }
}
