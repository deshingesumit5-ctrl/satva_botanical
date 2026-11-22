<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerGstRegistration extends Model
{
    protected $table = 'customer_gst_registrations';
    protected $guarded = [];

    protected $casts = [
        'effective_date' => 'date',
        'is_default'     => 'boolean',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function state()
    {
        return $this->belongsTo(StateMaster::class, 'state_id');
    }
}
