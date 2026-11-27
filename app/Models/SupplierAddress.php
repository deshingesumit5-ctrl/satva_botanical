<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierAddress extends Model
{
    protected $table = 'supplier_addresses';
    protected $guarded = [];

    protected $casts = [
        'same_as_registered' => 'boolean',
        'is_default'         => 'boolean',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function state()
    {
        return $this->belongsTo(StateMaster::class, 'state_id');
    }
}
