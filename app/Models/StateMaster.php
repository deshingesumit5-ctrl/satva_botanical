<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class StateMaster extends Model
{
    protected $table = 'state_master';

    protected $guarded = [];

    public const STATE_TYPES = [
        'STATE'             => 'State',
        'UNION_TERRITORY'   => 'Union Territory',
        'SPECIAL_REFERENCE' => 'Special Reference',
    ];

    public function audits()
    {
        return $this->hasMany(StateMasterAudit::class, 'state_id')->orderByDesc('changed_at')->orderByDesc('id');
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'Active');
    }

    public function scopeExcludingSpecialReference(Builder $query): Builder
    {
        return $query->where('state_type', '!=', 'SPECIAL_REFERENCE');
    }

    public function getStateTypeLabelAttribute(): string
    {
        return self::STATE_TYPES[$this->state_type] ?? $this->state_type;
    }

    public function getDisplayLabelAttribute(): string
    {
        return "{$this->gst_state_code} - {$this->state_name}";
    }

    /**
     * Load states for dropdowns: active only (plus optional historical selected id),
     * excluding SPECIAL_REFERENCE unless $includeSpecial is true or it is the currently selected $includeId.
     */
    public static function dropdownOptions(?int $includeId = null, bool $includeSpecial = false)
    {
        return self::query()
            ->where(function (Builder $q) use ($includeId, $includeSpecial) {
                $q->where(function (Builder $act) use ($includeSpecial) {
                    $act->where('status', 'Active');
                    if (!$includeSpecial) {
                        $act->where('state_type', '!=', 'SPECIAL_REFERENCE');
                    }
                });
                if ($includeId) {
                    $q->orWhere('id', $includeId);
                }
            })
            ->orderBy('gst_state_code')
            ->orderBy('state_name')
            ->get();
    }
}
