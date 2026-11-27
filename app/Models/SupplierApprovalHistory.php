<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierApprovalHistory extends Model
{
    public $timestamps = false;
    protected $table = 'supplier_approval_histories';
    protected $guarded = [];

    protected $casts = [
        'action_at' => 'datetime',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function actionByUser()
    {
        return $this->belongsTo(User::class, 'action_by');
    }
}
