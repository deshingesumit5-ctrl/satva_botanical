<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialInitialStock extends Model
{
    protected $table = 'material_initial_stocks';
    protected $guarded = [];

    protected $casts = [
        'initial_stock_date'     => 'date',
        'total_initial_quantity' => 'decimal:4',
        'posted_at'              => 'datetime',
    ];

    public function material()
    {
        return $this->belongsTo(Material::class, 'material_id');
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class, 'uom_id');
    }

    public function details()
    {
        return $this->hasMany(MaterialInitialStockDetail::class, 'initial_stock_id')->orderBy('id');
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
