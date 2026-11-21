<?php

namespace App\Http\Requests\Masters;

use Illuminate\Foundation\Http\FormRequest;

class StoreStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('name') && !$this->filled('stage_name')) {
            $this->merge(['stage_name' => $this->input('name')]);
        }
        if ($this->filled('code') && !$this->filled('stage_code')) {
            $this->merge(['stage_code' => $this->input('code')]);
        }
        if ($this->filled('remarks') && !$this->has('description')) {
            $this->merge(['description' => $this->input('remarks')]);
        }
        if ($this->has('stage_name')) {
            $this->merge(['stage_name' => trim((string) $this->input('stage_name'))]);
        }
        if ($this->has('stage_code')) {
            $this->merge(['stage_code' => trim((string) $this->input('stage_code')) ?: null]);
        }
        if (!$this->has('category')) {
            $this->merge(['category' => 'Processing']);
        }
        if (!$this->filled('duration_uom')) {
            $this->merge(['duration_uom' => 'Hours']);
        }
        if (!$this->filled('status')) {
            $this->merge(['status' => 'Active']);
        }
        if ($this->filled('standard_duration_hours') && !$this->filled('default_duration')) {
            $hours = (float) $this->input('standard_duration_hours');
            if ($hours > 0 && fmod($hours, 1.0) !== 0.0) {
                $this->merge([
                    'default_duration' => max(1, (int) round($hours * 60)),
                    'duration_uom'     => 'Minutes',
                ]);
            } elseif ($hours > 0) {
                $this->merge([
                    'default_duration' => (int) $hours,
                    'duration_uom'     => 'Hours',
                ]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'stage_code'               => 'nullable|string|max:30|unique:stages,stage_code',
            'stage_name'               => 'required|string|max:100',
            'category'                 => 'required|in:Processing,Treatment,Separation,Drying',
            'qc_available'             => 'boolean',
            'allow_multiple_entry'     => 'boolean',
            'equipment_mandatory'      => 'boolean',
            'input_type'               => 'nullable|string|max:100',
            'output_type'              => 'nullable|string|max:100',
            'description'              => 'nullable|string',
            'instructions'             => 'nullable|string',
            'default_equipment_id'     => 'nullable|exists:equipments,id',
            'default_duration'         => 'nullable|integer|min:1',
            'duration_uom'             => 'required|in:Minutes,Hours',
            'status'                   => 'required|in:Active,Inactive',
            'parameter_ids'            => 'nullable|array',
            'parameter_ids.*'          => 'integer|exists:parameters,id',
        ];
    }
}
