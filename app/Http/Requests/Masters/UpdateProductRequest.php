<?php

namespace App\Http\Requests\Masters;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $product = $this->route('product');

        if (!$this->has('product_type')) {
            $this->merge(['product_type' => $product?->product_type ?? 'Finished Goods']);
        }
        if (!$this->has('purchase_price')) {
            $this->merge(['purchase_price' => $product?->purchase_price ?? 0]);
        }
        if (!$this->has('selling_price')) {
            $this->merge(['selling_price' => $product?->selling_price ?? 0]);
        }
        if (!$this->has('rack_number')) {
            $this->merge(['rack_number' => $product?->rack_number ?? '0']);
        } else {
            $this->merge(['rack_number' => trim((string) $this->input('rack_number'))]);
        }
        if (!$this->has('part_number')) {
            $this->merge(['part_number' => $product?->part_number ?? '0']);
        } elseif (trim((string) $this->input('part_number')) === '') {
            $this->merge(['part_number' => '0']);
        }
        if (!$this->has('min_stock')) {
            $this->merge(['min_stock' => $product?->min_stock ?? 0]);
        }
        if (!$this->has('moq')) {
            $this->merge(['moq' => $product?->moq ?? 0]);
        } elseif (trim((string) $this->input('moq')) === '') {
            $this->merge(['moq' => 0]);
        }
        if ($this->has('default_warehouse_id') && trim((string) $this->input('default_warehouse_id')) === '') {
            $this->merge(['default_warehouse_id' => null]);
        }
        if ($this->has('default_storage_location_id') && trim((string) $this->input('default_storage_location_id')) === '') {
            $this->merge(['default_storage_location_id' => null]);
        }

        // GST & Cess conditional normalization
        if ($this->has('gst_applicable')) {
            $gstApplicable = $this->boolean('gst_applicable');
        } elseif ($this->filled('gst_rate') && (float) $this->input('gst_rate') > 0) {
            $gstApplicable = true;
        } else {
            $gstApplicable = (bool) ($product?->gst_applicable ?? true);
        }
        $this->merge(['gst_applicable' => $gstApplicable]);

        if (!$gstApplicable) {
            $this->merge([
                'gst_rate'        => 0,
                'cess_applicable' => false,
                'cess_rate'       => null,
            ]);
        } else {
            if (!$this->has('gst_rate')) {
                $this->merge(['gst_rate' => $product?->gst_rate !== null ? (int) $product->gst_rate : 0]);
            }
            $cessApplicable = $this->has('cess_applicable')
                ? $this->boolean('cess_applicable')
                : (bool) ($product?->cess_applicable ?? false);
            $this->merge(['cess_applicable' => $cessApplicable]);
            if (!$cessApplicable) {
                $this->merge(['cess_rate' => null]);
            } elseif ($this->has('cess_rate') && trim((string) $this->input('cess_rate')) === '') {
                $this->merge(['cess_rate' => null]);
            }
        }

        // Shelf Life conditional normalization
        if ($this->has('shelf_life_applicable')) {
            $shelfApplicable = $this->boolean('shelf_life_applicable');
        } elseif ($this->filled('shelf_life') && (int) $this->input('shelf_life') > 0) {
            $shelfApplicable = true;
        } else {
            $shelfApplicable = (bool) ($product?->shelf_life_applicable ?? false);
        }
        $this->merge(['shelf_life_applicable' => $shelfApplicable]);

        if (!$shelfApplicable) {
            $this->merge([
                'shelf_life'      => null,
                'shelf_life_unit' => trim((string) $this->input('shelf_life_unit')) ?: ($product?->shelf_life_unit ?: 'Months'),
            ]);
        } else {
            if (!$this->has('shelf_life_unit')) {
                $this->merge(['shelf_life_unit' => $product?->shelf_life_unit ?: 'Months']);
            }
        }
    }

    public function rules(): array
    {
        $gstOn = $this->boolean('gst_applicable');
        $cessOn = $gstOn && $this->boolean('cess_applicable');
        $shelfOn = $this->boolean('shelf_life_applicable');

        return [
            'name'                        => 'required|string|max:150',
            'product_type'                => 'required|string|max:50',
            'product_category_id'         => 'required|exists:product_categories,id',
            'base_uom_id'                 => 'required|exists:uoms,id',
            'hsn_code'                    => 'nullable|string|max:20',
            'purchase_price'              => 'required|numeric|min:0',
            'selling_price'               => 'required|numeric|min:0',
            'gst_applicable'              => 'boolean',
            'gst_rate'                    => $gstOn ? 'required|numeric|in:0,5,12,18,28' : 'nullable|numeric|in:0,5,12,18,28',
            'cess_applicable'             => 'boolean',
            'cess_rate'                   => $cessOn ? 'required|numeric|min:0|max:100' : 'nullable|numeric|min:0|max:100',
            'part_number'                 => 'nullable|string|max:60',
            'rack_number'                 => 'required|string|max:60',
            'default_warehouse_id'        => 'nullable|exists:warehouses,id',
            'default_storage_location_id' => 'nullable|exists:storage_locations,id',
            'status'                      => 'required|in:Active,Inactive',
            'min_stock'                   => 'required|numeric|min:0',
            'moq'                         => 'nullable|numeric|min:0',
            'description'                 => 'nullable|string',
            'alternate_uom_id'            => 'nullable|exists:uoms,id',
            'conversion_factor'           => 'nullable|numeric|min:0.0001',
            'shelf_life_applicable'       => 'boolean',
            'shelf_life'                  => $shelfOn ? 'required|integer|min:1' : 'nullable|integer|min:1',
            'shelf_life_unit'             => $shelfOn ? 'required|in:Days,Months,Years' : 'nullable|in:Days,Months,Years',
            'storage_instructions'        => 'nullable|string',
            'remarks'                     => 'nullable|string',
            'batch_tracking'              => 'boolean',
            'manufacturing_date_required' => 'boolean',
            'expiry_date_required'        => 'boolean',
            'qc_required'                 => 'boolean',
            'is_saleable'                 => 'boolean',
        ];
    }
}
