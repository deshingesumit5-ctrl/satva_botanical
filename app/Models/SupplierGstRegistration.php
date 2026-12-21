<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierGstRegistration extends Model
{
    protected $table = 'supplier_gst_registrations';
    protected $guarded = [];

    protected $casts = [
        'effective_date' => 'date',
        'effective_from' => 'date',
        'effective_to'   => 'date',
        'is_default'     => 'boolean',
        'verified_at'    => 'datetime',
    ];

    public function isCurrentlyEffective(?\Carbon\CarbonInterface $onDate = null): bool
    {
        $effStatus = $this->gst_status ?: $this->status;
        if ($effStatus !== 'Active') {
            return false;
        }
        $date = ($onDate ?? now())->toDateString();
        $from = $this->effective_from?->toDateString() ?? $this->effective_date?->toDateString();
        $to = $this->effective_to?->toDateString();
        if ($from && $date < $from) {
            return false;
        }
        if ($to && $date > $to) {
            return false;
        }
        return true;
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function state()
    {
        return $this->belongsTo(StateMaster::class, 'state_id');
    }

    public function verifiedByUser()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
