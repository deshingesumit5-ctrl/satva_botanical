<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryTransaction extends Model
{
    protected $table = 'inventory_transactions';
    protected $guarded = [];

    protected $casts = [
        'transaction_date' => 'datetime',
        'posted_at'        => 'datetime',
    ];

    public function details()
    {
        return $this->hasMany(InventoryTransactionDetail::class, 'inventory_transaction_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function postedByUser()
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
