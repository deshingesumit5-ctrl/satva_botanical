<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyGstRegistration extends Model
{
    protected $table = 'company_gst_registrations';
    protected $guarded = [];

    protected $casts = [
        'effective_date' => 'date',
        'is_default'     => 'boolean',
    ];

    public function companySetting()
    {
        return $this->belongsTo(CompanySetting::class, 'company_setting_id');
    }

    public function state()
    {
        return $this->belongsTo(StateMaster::class, 'state_id');
    }
}
