<?php

namespace App\Http\Requests\Masters;

use App\Models\Product;
use App\Models\StockLot;
use App\Models\StorageLocation;
use App\Models\Warehouse;
use App\Rules\UomDecimalPrecision;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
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
        if (!$this->has('moq') || trim((string) $this->input('moq')) === '') {
            $this->merge(['moq' => 0]);
        }
        if (!$this->has('status')) {
            $this->merge(['status' => 'Active']);
        }
        if ($this->has('opening_lot_no')) {
            $this->merge(['opening_lot_no' => trim((string) $this->input('opening_lot_no')) ?: null]);
        }
        if ($this->has('default_warehouse_id') && trim((string) $this->input('default_warehouse_id')) === '') {
            $this->merge(['default_warehouse_id' => null]);
        }
        if ($this->has('default_storage_location_id') && trim((string) $this->input('default_storage_location_id')) === '') {
            $this->merge(['default_storage_location_id' => null]);
        }

        // GST & Cess conditional normalization (supports both new toggles and legacy minimal payloads)
        $gstApplicable = $this->has('gst_applicable')
            ? $this->boolean('gst_applicable')
            : true;
        $this->merge(['gst_applicable' => $gstApplicable]);

        if (!$gstApplicable) {
            $this->merge([
                'gst_rate'        => 0,
                'cess_applicable' => false,
                'cess_rate'       => null,
            ]);
        } else {
            if (!$this->has('gst_rate')) {
                $this->merge(['gst_rate' => 0]);
            }
            $cessApplicable = $this->has('cess_applicable')
                ? $this->boolean('cess_applicable')
                : false;
            $this->merge(['cess_applicable' => $cessApplicable]);
            if (!$cessApplicable) {
                $this->merge(['cess_rate' => null]);
            } elseif ($this->has('cess_rate') && trim((string) $this->input('cess_rate')) === '') {
                $this->merge(['cess_rate' => null]);
            }
        }

        // Shelf Life conditional normalization (infers applicable if legacy shelf_life > 0 is provided)
        $shelfLifeApplicable = $this->has('shelf_life_applicable')
            ? $this->boolean('shelf_life_applicable')
            : ($this->filled('shelf_life') && (int) $this->input('shelf_life') > 0);
        $this->merge(['shelf_life_applicable' => $shelfLifeApplicable]);

        if (!$shelfLifeApplicable) {
            $this->merge([
                'shelf_life'      => null,
                'shelf_life_unit' => trim((string) $this->input('shelf_life_unit')) ?: 'Months',
            ]);
        } else {
            if (!$this->has('shelf_life_unit')) {
                $this->merge(['shelf_life_unit' => 'Months']);
            }
        }

        // Opening stock multi-row normalization
        $openingAvailable = $this->boolean('opening_stock_available');
        $this->merge(['opening_stock_available' => $openingAvailable]);

        if ($openingAvailable && is_array($this->input('opening_stock_rows'))) {
            $cleanedRows = [];
            foreach ($this->input('opening_stock_rows') as $idx => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $cleanedRows[$idx] = [
                    'lot_number'          => isset($row['lot_number']) ? (trim((string) $row['lot_number']) ?: null) : null,
                    'quantity'            => $row['quantity'] ?? null,
                    'mfg_date'            => isset($row['mfg_date']) ? (trim((string) $row['mfg_date']) ?: null) : null,
                    'expiry_date'         => isset($row['expiry_date']) ? (trim((string) $row['expiry_date']) ?: null) : null,
                    'qc_status'           => isset($row['qc_status']) ? (trim((string) $row['qc_status']) ?: null) : null,
                    'warehouse_id'        => isset($row['warehouse_id']) && $row['warehouse_id'] !== '' ? $row['warehouse_id'] : null,
                    'storage_location_id' => isset($row['storage_location_id']) && $row['storage_location_id'] !== '' ? $row['storage_location_id'] : null,
                ];
            }
            $this->merge(['opening_stock_rows' => array_values($cleanedRows)]);
        } elseif (!$openingAvailable) {
            $this->merge(['opening_stock_rows' => []]);
        }
    }

    public function rules(): array
    {
        $gstOn = $this->boolean('gst_applicable');
        $cessOn = $gstOn && $this->boolean('cess_applicable');
        $shelfOn = $this->boolean('shelf_life_applicable');
        $openingRowsOn = $this->boolean('opening_stock_available');

        $rules = [
            'name'                        => 'required|string|max:150',
            'product_type'                => 'required|string|max:50',
            'product_category_id'         => 'required|exists:product_categories,id',
            'base_uom_id'                 => 'required|exists:uoms,id',
            'hsn_code'                    => 'nullable|string|max:20',
            'product_code'                => 'nullable|string|max:30|unique:products,product_code',
            'opening_stock_available'     => 'boolean',
            'opening_quantity'            => 'nullable|numeric|min:0',
            'opening_lot_no'              => 'nullable|string|max:50|unique:stock_lots,lot_number',
            'opening_warehouse_id'        => 'nullable|exists:warehouses,id',
            'opening_stock_rows'          => $openingRowsOn ? 'required|array|min:1' : 'nullable|array',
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

        if ($openingRowsOn) {
            $rules['opening_stock_rows.*.lot_number'] = 'nullable|string|max:50';
            $rules['opening_stock_rows.*.quantity'] = 'required|numeric|gt:0';
            $rules['opening_stock_rows.*.mfg_date'] = 'nullable|date';
            $rules['opening_stock_rows.*.expiry_date'] = 'nullable|date';
            $rules['opening_stock_rows.*.qc_status'] = 'nullable|in:QC Approved,Released,QC Pending,QC Hold';
            $rules['opening_stock_rows.*.warehouse_id'] = 'required|exists:warehouses,id';
            $rules['opening_stock_rows.*.storage_location_id'] = 'nullable|exists:storage_locations,id';
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'opening_stock_rows.required'                   => 'Please add at least one opening stock lot row when Opening Stock Available is Yes.',
            'opening_stock_rows.min'                        => 'Please add at least one opening stock lot row when Opening Stock Available is Yes.',
            'opening_stock_rows.*.quantity.required'        => 'Lot quantity is required.',
            'opening_stock_rows.*.quantity.gt'              => 'Lot quantity must be greater than 0.',
            'opening_stock_rows.*.warehouse_id.required'    => 'Warehouse is required for each opening stock lot.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($this->boolean('opening_stock_available')) {
                $rows = $this->input('opening_stock_rows', []);
                if (!is_array($rows) || count($rows) === 0) {
                    return;
                }

                $hasInvCol = Schema::hasColumn('storage_locations', 'is_inventory_storage');
                $seenLots = [];

                foreach ($rows as $idx => $row) {
                    if (!is_array($row)) {
                        continue;
                    }

                    $qty = $row['quantity'] ?? null;
                    if ($qty !== null && $qty !== '' && (float) $qty > 0 && $this->filled('base_uom_id')) {
                        UomDecimalPrecision::check(
                            $qty,
                            $this->input('base_uom_id'),
                            fn ($msg) => $v->errors()->add("opening_stock_rows.{$idx}.quantity", $msg),
                            'Lot Quantity'
                        );
                    }

                    $lotNo = trim((string) ($row['lot_number'] ?? ''));
                    if ($lotNo !== '') {
                        $lotKey = mb_strtolower($lotNo);
                        if (isset($seenLots[$lotKey])) {
                            $v->errors()->add("opening_stock_rows.{$idx}.lot_number", "Duplicate Lot Number '{$lotNo}' in opening stock rows.");
                        } else {
                            $seenLots[$lotKey] = true;
                            if (StockLot::where('lot_number', $lotNo)->exists()) {
                                $v->errors()->add("opening_stock_rows.{$idx}.lot_number", "Lot Number '{$lotNo}' already exists in stock.");
                            }
                        }
                    }

                    $mfgDate = $row['mfg_date'] ?? null;
                    $expDate = $row['expiry_date'] ?? null;
                    if ($mfgDate && $expDate) {
                        try {
                            if (Carbon::parse($expDate)->lt(Carbon::parse($mfgDate))) {
                                $v->errors()->add("opening_stock_rows.{$idx}.expiry_date", 'Expiry Date must be on or after Manufacturing Date.');
                            }
                        } catch (\Throwable $e) {
                            // Handled by date rule
                        }
                    }

                    $whId = $row['warehouse_id'] ?? null;
                    if ($whId) {
                        $warehouse = Warehouse::find($whId);
                        if (!$warehouse || $warehouse->status !== 'Active') {
                            $v->errors()->add("opening_stock_rows.{$idx}.warehouse_id", 'Selected Warehouse must be Active.');
                            continue;
                        }

                        if ($warehouse->supportsDetailedLocationTracking()) {
                            $locId = $row['storage_location_id'] ?? null;
                            if (!$locId) {
                                $v->errors()->add(
                                    "opening_stock_rows.{$idx}.storage_location_id",
                                    "Storage Location is required for warehouse '{$warehouse->name}' because Detailed Location Tracking is enabled."
                                );
                            } else {
                                $loc = StorageLocation::find($locId);
                                if (!$loc || (int) $loc->warehouse_id !== (int) $warehouse->id || $loc->status !== 'Active') {
                                    $v->errors()->add(
                                        "opening_stock_rows.{$idx}.storage_location_id",
                                        'Selected Storage Location must be Active and belong to the selected Warehouse.'
                                    );
                                } elseif ($hasInvCol && !$loc->is_inventory_storage) {
                                    $v->errors()->add(
                                        "opening_stock_rows.{$idx}.storage_location_id",
                                        'Selected Storage Location is not eligible for inventory storage.'
                                    );
                                }
                            }
                        }
                    }
                }

                return;
            }

            // Backward-compatible single-lot opening stock validation
            $qty = (float) $this->input('opening_quantity', 0);
            if ($this->filled('opening_quantity') && $qty > 0 && $this->filled('base_uom_id')) {
                UomDecimalPrecision::check(
                    $this->input('opening_quantity'),
                    $this->input('base_uom_id'),
                    fn ($msg) => $v->errors()->add('opening_quantity', $msg),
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
