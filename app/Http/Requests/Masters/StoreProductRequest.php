<?php

namespace App\Http\Requests\Masters;

use App\Models\Product;
use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('product_code')) {
            $this->merge(['product_code' => trim((string) $this->input('product_code')) ?: null]);
        }
        if (!$this->has('product_type')) {
            $this->merge(['product_type' => 'Finished Goods']);
        }
        if (!$this->has('purchase_price')) {
            $this->merge(['purchase_price' => 0]);
        }
        if (!$this->has('selling_price')) {
            $this->merge(['selling_price' => 0]);
        }
        if (!$this->has('gst_rate')) {
            $this->merge(['gst_rate' => 0]);
        }
        if (!$this->has('rack_number')) {
            $this->merge(['rack_number' => '0']);
        } else {
            $this->merge(['rack_number' => trim((string) $this->input('rack_number'))]);
        }
        if (!$this->has('part_number') || trim((string) $this->input('part_number')) === '') {
            $this->merge(['part_number' => '0']);
        }
        if (!$this->has('min_stock')) {
            $this->merge(['min_stock' => 0]);
        }
        if (!$this->has('status')) {
            $this->merge(['status' => 'Active']);
        }
        if ($this->has('opening_lot_no')) {
            $this->merge(['opening_lot_no' => trim((string) $this->input('opening_lot_no')) ?: null]);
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
            'product_code'                => 'nullable|string|max:30|unique:products,product_code',
            'opening_quantity'            => 'nullable|numeric|min:0',
            'opening_lot_no'              => 'nullable|string|max:50|unique:stock_lots,lot_number',
            'opening_warehouse_id'        => 'nullable|exists:warehouses,id',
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

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $qty = (float) $this->input('opening_quantity', 0);
            if ($this->filled('opening_quantity') && $qty > 0 && $this->filled('base_uom_id')) {
                \App\Rules\UomDecimalPrecision::check(
                    $this->input('opening_quantity'),
                    $this->input('base_uom_id'),
                    fn($msg) => $v->errors()->add('opening_quantity', $msg),
                    'Opening Quantity'
                );
            }
            if ($qty > 0) {
                $whType = Product::resolveWarehouseType($this->input('product_type'));
                $resolvedWhId = $whType
                    ? Warehouse::where('status', 'Active')->where('type', $whType)->value('id')
                    : null;
                if (!$resolvedWhId && !$this->filled('opening_warehouse_id')) {
                    $v->errors()->add('opening_warehouse_id', 'Warehouse is required when opening quantity is greater than 0.');
                }
            }
        });
    }
}
