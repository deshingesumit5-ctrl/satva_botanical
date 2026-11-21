<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Stage extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'stage_code',
        'stage_name',
        'code',
        'name',
        'category',
        'description',
        'default_equipment_id',
        'default_duration',
        'duration_uom',
        'activity_required',
        'material_input_required',
        'material_output_required',
        'qc_available',
        'allow_multiple_entry',
        'equipment_mandatory',
        'input_type',
        'output_type',
        'instructions',
        'status',
    ];

    protected $casts = [
        'activity_required' => 'boolean',
        'material_input_required' => 'boolean',
        'material_output_required' => 'boolean',
        'qc_available' => 'boolean',
        'allow_multiple_entry' => 'boolean',
        'equipment_mandatory' => 'boolean',
        'default_duration' => 'integer',
    ];

    public function getNameAttribute()
    {
        return $this->attributes['stage_name'] ?? $this->attributes['name'] ?? '';
    }

    public function getCodeAttribute()
    {
        return $this->attributes['stage_code'] ?? $this->attributes['code'] ?? '';
    }

    public function setNameAttribute($value)
    {
        $this->attributes['stage_name'] = $value;
    }

    public function setCodeAttribute($value)
    {
        $this->attributes['stage_code'] = $value;
    }

    public function defaultEquipment()
    {
        return $this->belongsTo(Equipment::class, 'default_equipment_id');
    }

    public function recipeStages()
    {
        return $this->hasMany(RecipeStage::class);
    }

    public function parameters()
    {
        return $this->belongsToMany(Parameter::class, 'stage_parameters')
            ->withPivot('sort_order')
            ->withTimestamps()
            ->orderBy('stage_parameters.sort_order');
    }
}
