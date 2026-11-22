<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    protected $guarded = [];

    protected $casts = [
        'gst_registered' => 'boolean',
    ];

    public function stateMaster()
    {
        return $this->belongsTo(StateMaster::class, 'state_id');
    }

    public function gstRegistrations()
    {
        return $this->hasMany(CompanyGstRegistration::class, 'company_setting_id')
            ->orderByDesc('is_default')
            ->orderBy('id');
    }

    public function defaultGstRegistration()
    {
        return $this->hasOne(CompanyGstRegistration::class, 'company_setting_id')
            ->where('status', 'Active')
            ->orderByDesc('is_default')
            ->orderBy('id');
    }
}
