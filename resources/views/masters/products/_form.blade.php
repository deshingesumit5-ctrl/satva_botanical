@php
    $isEdit = isset($product) && $product->exists;
    $materialTypes = \App\Models\Product::materialTypes();
    $currentMaterialType = old('product_type', $isEdit ? $product->product_type : '');
    $showLegacyType = $currentMaterialType && !in_array($currentMaterialType, $materialTypes, true);
    $currentGst = old('gst_rate', $isEdit && $product->gst_rate !== null ? (string) (int) $product->gst_rate : '');
    $gstOptions = ['0', '5', '12', '18', '28'];
    $moreOptionsId = 'productMoreOptions_' . ($isEdit ? $product->id : 'create');
    $rackList = $rackOptions ?? collect();
    $currentRack = trim((string) old('rack_number', $isEdit ? ($product->rack_number ?? '') : ''));
    $rackMatched = $currentRack !== '' && $rackList->contains(fn ($r) => (string) $r->location_code === $currentRack);
@endphp

<div class="row g-3">
    <!-- Row 1 -->
    <div class="col-md-3 col-12">
        <label class="form-label required">Product Name</label>
        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
            value="{{ old('name', $isEdit ? $product->name : '') }}" required placeholder="Product name">
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label required">Material Type</label>
        <select name="product_type" id="productMaterialType" class="form-select @error('product_type') is-invalid @enderror" required>
            <option value="">-- Select Type --</option>
            @if($showLegacyType)
                <option value="{{ $currentMaterialType }}" selected>{{ $currentMaterialType }}</option>
            @endif
            @foreach($materialTypes as $mType)
                <option value="{{ $mType }}" {{ $currentMaterialType === $mType ? 'selected' : '' }}>{{ $mType }}</option>
            @endforeach
        </select>
        @error('product_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label required">Category</label>
        <select name="product_category_id" class="form-select @error('product_category_id') is-invalid @enderror" required>
            <option value="">Select Category</option>
            @foreach($categories as $cat)
                <option value="{{ $cat->id }}" {{ (string) old('product_category_id', $isEdit ? $product->product_category_id : '') === (string) $cat->id ? 'selected' : '' }}>
                    {{ $cat->name }}
                </option>
            @endforeach
        </select>
        @error('product_category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label required">Unit</label>
        <select name="base_uom_id" id="productBaseUomSelect" class="form-select uom-select @error('base_uom_id') is-invalid @enderror" data-uom-step-target="#openingQuantityInput" required>
            <option value="">Select Unit</option>
            @foreach($uoms as $u)
                <option value="{{ $u->id }}" data-uom-precision="{{ $u->decimal_precision ?? 2 }}" {{ (string) old('base_uom_id', $isEdit ? $product->base_uom_id : '') === (string) $u->id ? 'selected' : '' }}>
                    {{ $u->display_label }}@if($u->status !== 'Active') (Inactive)@endif
                </option>
            @endforeach
        </select>
        @error('base_uom_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <!-- Row 2 -->
    <div class="col-md-3 col-12">
        <label class="form-label">HSN No</label>
        <input type="text" name="hsn_code" class="form-control @error('hsn_code') is-invalid @enderror"
            value="{{ old('hsn_code', $isEdit ? $product->hsn_code : '') }}" placeholder="HSN No">
        @error('hsn_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">
            SKU
            @if(!$isEdit)
                <span class="text-primary fw-normal text-lowercase" style="font-size: 10.5px;">(keep blank, it autogenerates)</span>
            @endif
        </label>
        @if($isEdit)
            <input type="text" class="form-control" value="{{ $product->product_code }}" readonly disabled>
        @else
            <input type="text" name="product_code" class="form-control @error('product_code') is-invalid @enderror"
                value="{{ old('product_code') }}" placeholder="SKU">
            @error('product_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @endif
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">
            Quantity
            <span class="text-primary fw-normal text-lowercase" style="font-size: 10.5px;">(opening stock)</span>
        </label>
        @if($isEdit)
            <input type="text" class="form-control" value="{{ number_format((float) ($currentStockQty ?? 0), 2, '.', '') }}" readonly disabled>
            <div class="form-text text-muted small">Use Stock Adjustment to change stock</div>
        @else
            <input type="number" step="0.0001" min="0" name="opening_quantity" id="openingQuantityInput"
                class="form-control @error('opening_quantity') is-invalid @enderror"
                value="{{ old('opening_quantity', '0') }}" placeholder="0">
            @error('opening_quantity')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @endif
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">
            Lot No
            <span class="text-primary fw-normal text-lowercase" style="font-size: 10.5px;">(Opening)</span>
        </label>
        @if($isEdit)
            <input type="text" class="form-control" value="{{ $openingLotNo ?? '-' }}" readonly disabled>
            <div class="form-text text-muted small">Use Stock Adjustment to change stock</div>
        @else
            <input type="text" name="opening_lot_no" class="form-control @error('opening_lot_no') is-invalid @enderror"
                value="{{ old('opening_lot_no') }}" placeholder="Enter Lot No">
            @error('opening_lot_no')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @endif
    </div>

    @if(!$isEdit)
        <!-- Conditional Warehouse select when Quantity > 0 and Material Type cannot auto-resolve a warehouse -->
        <div class="col-12 d-none" id="openingWarehouseWrap">
            <div class="p-2 rounded border bg-light">
                <label class="form-label required mb-1">Opening Stock Warehouse</label>
                <select name="opening_warehouse_id" id="openingWarehouseSelect" class="form-select @error('opening_warehouse_id') is-invalid @enderror">
                    <option value="">Select Warehouse</option>
                    @foreach($warehouses as $wh)
                        <option value="{{ $wh->id }}" {{ (string) old('opening_warehouse_id') === (string) $wh->id ? 'selected' : '' }}>
                            {{ $wh->name }} ({{ $wh->type }})
                        </option>
                    @endforeach
                </select>
                <div class="form-text small">Required because no default warehouse matches the selected Material Type.</div>
                @error('opening_warehouse_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    @endif

    <!-- Row 3 -->
    <div class="col-md-3 col-12">
        <label class="form-label required">Purchase Price</label>
        <input type="number" step="0.01" min="0" name="purchase_price" class="form-control @error('purchase_price') is-invalid @enderror"
            value="{{ old('purchase_price', $isEdit ? number_format((float) ($product->purchase_price ?? 0), 2, '.', '') : '') }}"
            required placeholder="Price">
        @error('purchase_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label required">Selling Price</label>
        <input type="number" step="0.01" min="0" name="selling_price" class="form-control @error('selling_price') is-invalid @enderror"
            value="{{ old('selling_price', $isEdit ? number_format((float) ($product->selling_price ?? 0), 2, '.', '') : '') }}"
            required placeholder="mrp">
        @error('selling_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label required">GST</label>
        <select name="gst_rate" class="form-select @error('gst_rate') is-invalid @enderror" required>
            <option value="">Select GST %</option>
            @foreach($gstOptions as $gst)
                <option value="{{ $gst }}" {{ (string) $currentGst === (string) $gst ? 'selected' : '' }}>{{ $gst }}%</option>
            @endforeach
        </select>
        @error('gst_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">Part Number</label>
        <input type="text" name="part_number" class="form-control @error('part_number') is-invalid @enderror"
            value="{{ old('part_number', $isEdit ? ($product->part_number ?? '0') : '0') }}" placeholder="0">
        @error('part_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <!-- Row 4 -->
    <div class="col-md-3 col-12">
        <label class="form-label required">Rack Number</label>
        <select name="rack_number" id="productRackNumberSelect" class="form-select @error('rack_number') is-invalid @enderror" data-searchable="1" required>
            <option value="">Select Rack Number</option>
            @foreach($rackList as $rackLoc)
                @php
                    $rackLabel = $rackLoc->location_code
                        . ($rackLoc->rack_no ? ' (' . $rackLoc->rack_no . ')' : '')
                        . ' — ' . $rackLoc->name
                        . ($rackLoc->warehouse ? ' [' . $rackLoc->warehouse->name . ']' : '');
                @endphp
                <option value="{{ $rackLoc->location_code }}" {{ $currentRack === (string) $rackLoc->location_code ? 'selected' : '' }}>
                    {{ $rackLabel }}
                </option>
            @endforeach
            @if($currentRack !== '' && !$rackMatched)
                <option value="{{ $currentRack }}" selected>{{ $currentRack === '0' ? '0 (Legacy / Unassigned)' : $currentRack . ' (Legacy)' }}</option>
            @endif
        </select>
        @error('rack_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label required">Status</label>
        <select name="status" data-keep-select="1" class="form-select @error('status') is-invalid @enderror" required>
            <option value="Active" {{ old('status', $isEdit ? $product->status : 'Active') === 'Active' ? 'selected' : '' }}>Active</option>
            <option value="Inactive" {{ old('status', $isEdit ? $product->status : 'Active') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label required">Minimum Order Alert Quantity</label>
        <input type="number" step="0.0001" min="0" name="min_stock" class="form-control @error('min_stock') is-invalid @enderror"
            value="{{ old('min_stock', $isEdit ? (float) ($product->min_stock ?? 0) : '0') }}" required placeholder="0">
        @error('min_stock')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">Description</label>
        <textarea name="description" class="form-control @error('description') is-invalid @enderror" rows="2"
            placeholder="Enter description">{{ old('description', $isEdit ? $product->description : '') }}</textarea>
        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

<!-- Collapsed More Options -->
<div class="mt-4 pt-3 border-top">
    <button class="btn btn-sm btn-outline-secondary d-flex align-items-center gap-2" type="button"
        data-bs-toggle="collapse" data-bs-target="#{{ $moreOptionsId }}" aria-expanded="false">
        <i class="bi bi-sliders"></i>
        <span>More options</span>
        <i class="bi bi-chevron-down small"></i>
    </button>

    <div class="collapse mt-3" id="{{ $moreOptionsId }}">
        <div class="p-3 bg-light rounded border">
            <div class="row g-3 mb-3">
                <div class="col-md-4 col-12">
                    <label class="form-label">Shelf Life (Months)</label>
                    <input type="number" min="1" name="shelf_life" class="form-control"
                        value="{{ old('shelf_life', $isEdit ? $product->shelf_life : '') }}" placeholder="e.g. 24">
                </div>
                <div class="col-md-4 col-12">
                    <label class="form-label">Alternate UOM</label>
                    <select name="alternate_uom_id" class="form-select">
                        <option value="">None</option>
                        @foreach($allUoms ?? $uoms as $au)
                            <option value="{{ $au->id }}" {{ (string) old('alternate_uom_id', $isEdit ? $product->alternate_uom_id : '') === (string) $au->id ? 'selected' : '' }}>
                                {{ $au->display_label }}@if($au->status !== 'Active') (Inactive)@endif
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 col-12">
                    <label class="form-label">Conversion Factor</label>
                    <input type="number" step="0.0001" min="0.0001" name="conversion_factor" class="form-control"
                        value="{{ old('conversion_factor', $isEdit ? $product->conversion_factor : '') }}" placeholder="e.g. 1.0000">
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">Storage Instructions</label>
                <textarea name="storage_instructions" class="form-control" rows="2"
                    placeholder="Store in airtight containers below 25°C in dry place...">{{ old('storage_instructions', $isEdit ? $product->storage_instructions : '') }}</textarea>
            </div>

            <div class="row g-3">
                <div class="col-md-4 col-12">
                    <input type="hidden" name="is_saleable" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_saleable" value="1" id="prodSaleable"
                            {{ old('is_saleable', $isEdit ? $product->is_saleable : true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="prodSaleable">Saleable</label>
                    </div>
                </div>
                <div class="col-md-4 col-12">
                    <input type="hidden" name="batch_tracking" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="batch_tracking" value="1" id="batchTrack"
                            {{ old('batch_tracking', $isEdit ? $product->batch_tracking : true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="batchTrack">Batch Tracking Required</label>
                    </div>
                </div>
                <div class="col-md-4 col-12">
                    <input type="hidden" name="qc_required" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="qc_required" value="1" id="qcReq"
                            {{ old('qc_required', $isEdit ? $product->qc_required : true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="qcReq">Mandatory QC Testing</label>
                    </div>
                </div>
                <div class="col-md-4 col-12">
                    <input type="hidden" name="manufacturing_date_required" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="manufacturing_date_required" value="1" id="mfgReq"
                            {{ old('manufacturing_date_required', $isEdit ? $product->manufacturing_date_required : true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="mfgReq">Require Mfg Date</label>
                    </div>
                </div>
                <div class="col-md-4 col-12">
                    <input type="hidden" name="expiry_date_required" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="expiry_date_required" value="1" id="expReq"
                            {{ old('expiry_date_required', $isEdit ? $product->expiry_date_required : true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="expReq">Require Expiry Date</label>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
