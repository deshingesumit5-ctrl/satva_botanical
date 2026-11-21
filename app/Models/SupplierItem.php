<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierItem extends Model
{
    protected $fillable = [
        'supplier_id',
        'item_type',
        'material_id',
        'product_id',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function material()
    {
        return $this->belongsTo(Material::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Return a prefixed key (e.g. "material:1" or "product:2") for form selection.
     */
    public function getSelectionKeyAttribute(): string
    {
        return $this->item_type === 'material'
            ? 'material:' . $this->material_id
            : 'product:' . $this->product_id;
    }

    /**
     * Return the linked item display name.
     */
    public function getDisplayNameAttribute(): string
    {
        if ($this->item_type === 'material') {
            return $this->material ? "{$this->material->name} ({$this->material->material_code})" : 'Material';
        }
        return $this->product ? "{$this->product->name} ({$this->product->product_code})" : 'Product';
    }
}
