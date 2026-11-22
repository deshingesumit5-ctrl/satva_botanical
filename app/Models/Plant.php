<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plant extends Model
{
    use SoftDeletes;
    protected $guarded = [];

    public function stateMaster()
    {
        return $this->belongsTo(StateMaster::class, 'state_id');
    }

    public function departments()
    {
        return $this->hasMany(Department::class);
    }

    public function warehouses()
    {
        return $this->hasMany(Warehouse::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }
}
