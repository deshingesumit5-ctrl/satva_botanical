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
        if (!$this->has('gst_rate')) {
            $this->merge(['gst_rate' => $product?->gst_rate !== null ? (int) $product->gst_rate : 0]);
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
    }

    public function rules(): array
    {
        return [
            'name'                        => 'required|string|max:150',
            'product_type'                => 'required|string|max:50',
            'product_category_id'         => 'required|exists:product_categories,id',
            'base_uom_id'                 => 'required|exists:uoms,id',
            'hsn_code'                    => 'nullable|string|max:20',
            'purchase_price'              => 'required|numeric|min:0',
            'selling_price'               => 'required|numeric|min:0',
            'gst_rate'                    => 'required|numeric|in:0,5,12,18,28',
            'part_number'                 => 'nullable|string|max:60',
            'rack_number'                 => 'required|string|max:60',
            'status'                      => 'required|in:Active,Inactive',
            'min_stock'                   => 'required|numeric|min:0',
            'description'                 => 'nullable|string',
            'alternate_uom_id'            => 'nullable|exists:uoms,id',
            'conversion_factor'           => 'nullable|numeric|min:0.0001',
            'shelf_life'                  => 'nullable|integer|min:1',
            'storage_instructions'        => 'nullable|string',
            'batch_tracking'              => 'boolean',
            'manufacturing_date_required' => 'boolean',
            'expiry_date_required'        => 'boolean',
            'qc_required'                 => 'boolean',
            'is_saleable'                 => 'boolean',
        ];
    }
}
