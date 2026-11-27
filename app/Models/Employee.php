<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'employee_code',
        'employee_name',
        'department_id',
        'plant_id',
        'designation',
        'default_role_id',
        'mobile',
        'email',
        'joining_date',
        'employment_status',
        'remarks',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'joining_date' => 'date',
    ];

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function plant()
    {
        return $this->belongsTo(Plant::class);
    }

    public function defaultRole()
    {
        return $this->belongsTo(Role::class, 'default_role_id');
    }

    public function user()
    {
        return $this->hasOne(User::class, 'employee_id');
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
