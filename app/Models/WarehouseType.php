<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WarehouseType extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    public function warehouses()
    {
        return $this->hasMany(Warehouse::class, 'warehouse_type_id');
    }

    public static function generateNextCode(): string
    {
        $count = static::withTrashed()->count() + 1;
        do {
            $code = 'WT-' . str_pad((string) $count, 3, '0', STR_PAD_LEFT);
            $exists = static::withTrashed()->where('code', $code)->exists();
            $count++;
        } while ($exists);

        return $code;
    }
}
