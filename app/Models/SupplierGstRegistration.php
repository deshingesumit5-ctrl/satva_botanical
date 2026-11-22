<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierGstRegistration extends Model
{
    protected $table = 'supplier_gst_registrations';
    protected $guarded = [];

    protected $casts = [
        'effective_date' => 'date',
        'is_default'     => 'boolean',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function state()
    {
        return $this->belongsTo(StateMaster::class, 'state_id');
    }
}
