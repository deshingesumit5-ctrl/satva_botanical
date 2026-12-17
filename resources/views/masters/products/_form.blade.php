@php
    $isEdit = isset($product) && $product->exists;
    $materialTypes = \App\Models\Product::materialTypes();
    $currentMaterialType = old('product_type', $isEdit ? $product->product_type : '');
    $showLegacyType = $currentMaterialType && !in_array($currentMaterialType, $materialTypes, true);

    $currentStatus = old('status', $isEdit ? $product->status : 'Active');

    $gstOptions = ['0', '5', '12', '18', '28'];
    $currentGstApplicable = (bool) old('gst_applicable', $isEdit ? ($product->gst_applicable ?? true) : true);
    $currentGst = old('gst_rate', $isEdit && $product->gst_rate !== null ? (string) (int) $product->gst_rate : '18');
    if ($currentGst !== '' && !in_array((string) $currentGst, $gstOptions, true)) {
        $gstOptions[] = (string) $currentGst;
        usort($gstOptions, fn ($a, $b) => (float) $a <=> (float) $b);
    }
    $currentCessApplicable = (bool) old('cess_applicable', $isEdit ? ($product->cess_applicable ?? false) : false);
    $currentCessRate = old(
        'cess_rate',
        $isEdit && $product->cess_rate !== null
            ? number_format((float) $product->cess_rate, 2, '.', '')
            : ''
    );

    $currentShelfApplicable = (bool) old(
        'shelf_life_applicable',
        $isEdit
            ? ($product->shelf_life_applicable ?? ($product->shelf_life !== null && (int) $product->shelf_life > 0))
            : ($errors->has('shelf_life') || old('shelf_life') !== null)
    );
    $currentShelfLife = old('shelf_life', $isEdit ? $product->shelf_life : '');
    $currentShelfUnit = old('shelf_life_unit', $isEdit ? ($product->shelf_life_unit ?: 'Months') : 'Months');

    $rackList = $rackOptions ?? collect();
    $currentRack = trim((string) old('rack_number', $isEdit ? ($product->rack_number ?? '') : ''));
    $rackMatched = $currentRack !== '' && $rackList->contains(fn ($r) => (string) $r->location_code === $currentRack);

    $currentDefaultWhId = old('default_warehouse_id', $isEdit ? $product->default_warehouse_id : '');
    $currentDefaultLocId = old('default_storage_location_id', $isEdit ? $product->default_storage_location_id : '');

    $selectedBaseUomId = (int) old('base_uom_id', $isEdit ? $product->base_uom_id : 0);
    $selectedUomObj = $uoms->firstWhere('id', $selectedBaseUomId);
    $uomCodeLabel = $selectedUomObj?->uom_code ?: ($isEdit ? ($product->baseUom?->uom_code ?? 'UNIT') : 'UNIT');
    $uomPrecision = max(0, min(4, (int) ($selectedUomObj?->decimal_precision ?? ($isEdit ? ($product->baseUom?->decimal_precision ?? 2) : 2))));

    $currentSaleable = (bool) old('is_saleable', $isEdit ? $product->is_saleable : true);
    $currentBatchTracking = (bool) old('batch_tracking', $isEdit ? $product->batch_tracking : true);
    $currentQcRequired = (bool) old('qc_required', $isEdit ? $product->qc_required : true);
    $currentMfgRequired = (bool) old('manufacturing_date_required', $isEdit ? $product->manufacturing_date_required : true);
    $currentExpRequired = (bool) old('expiry_date_required', $isEdit ? $product->expiry_date_required : true);

    $moqDefault = $isEdit
        ? (rtrim(rtrim(number_format((float) ($product->moq ?? 0), 4, '.', ''), '0'), '.') ?: '0')
        : '0';
    $minStockDefault = $isEdit
        ? (rtrim(rtrim(number_format((float) ($product->min_stock ?? 0), 4, '.', ''), '0'), '.') ?: '0')
        : '0';

    $oldOpeningRows = old('opening_stock_rows');
    $hasOldOpeningRows = is_array($oldOpeningRows) && count($oldOpeningRows) > 0;
    $openingStockAvailable = (bool) old('opening_stock_available', $hasOldOpeningRows);
    $openingRows = is_array($oldOpeningRows) ? array_values($oldOpeningRows) : [];

    $whMapData = $warehouseLocationsMap ?? [];
    $matTypeWhMapData = $materialTypeWarehouseMap ?? [];
    $qcStatusOptions = \App\Models\Product::OPENING_QC_STATUSES;
    $shelfLifeUnits = \App\Models\Product::SHELF_LIFE_UNITS;
@endphp

<div class="product-master-form" id="productMasterFormRoot" data-is-edit="{{ $isEdit ? '1' : '0' }}">
    <div class="row g-3 product-cards-grid">

        {{-- ============================================================== --}}
        {{-- TOP ROW: Card 1 & Card 2 (Equal 2-Column)                      --}}
        {{-- ============================================================== --}}
        <div class="col-lg-6 col-12 d-flex">
            <section class="pm-card w-100">
                <div class="pm-card-header">
                    <i class="bi bi-box-seam pm-card-icon"></i>
                    <h6 class="pm-card-title">1. Basic Product Information</h6>
                </div>
                <div class="pm-card-body">
                    <div class="row g-3">
                        <div class="col-md-6 col-12">
                            <label class="form-label required">Product Name</label>
                            <input type="text" name="name"
                                class="form-control @error('name') is-invalid @enderror"
                                value="{{ old('name', $isEdit ? $product->name : '') }}"
                                required placeholder="e.g. Ashwagandha Extract">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6 col-12">
                            <label class="form-label required">Category</label>
                            <select name="product_category_id"
                                class="form-select @error('product_category_id') is-invalid @enderror" required>
                                <option value="">Select Category</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->id }}" {{ (string) old('product_category_id', $isEdit ? $product->product_category_id : '') === (string) $cat->id ? 'selected' : '' }}>
                                        {{ $cat->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('product_category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6 col-12">
                            <label class="form-label required">Material Type</label>
                            <select name="product_type" id="productMaterialType"
                                class="form-select @error('product_type') is-invalid @enderror" required>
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

                        <div class="col-md-6 col-12">
                            <label class="form-label required">Status</label>
                            <div class="pm-status-select-wrap">
                                <span class="pm-status-dot {{ $currentStatus === 'Inactive' ? 'is-inactive' : 'is-active' }}" id="productStatusDot"></span>
                                <select name="status" id="productStatusSelect" data-keep-select="1" data-keep-status-select="1"
                                    class="form-select pm-status-select @error('status') is-invalid @enderror" required>
                                    <option value="Active" {{ $currentStatus === 'Active' ? 'selected' : '' }}>Active</option>
                                    <option value="Inactive" {{ $currentStatus === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                                </select>
                            </div>
                            @error('status')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">Description</label>
                            <textarea name="description"
                                class="form-control @error('description') is-invalid @enderror"
                                rows="2" placeholder="Enter description">{{ old('description', $isEdit ? $product->description : '') }}</textarea>
                            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div class="col-lg-6 col-12 d-flex">
            <section class="pm-card w-100">
                <div class="pm-card-header">
                    <i class="bi bi-tag pm-card-icon"></i>
                    <h6 class="pm-card-title">2. Unit &amp; Product Identification</h6>
                </div>
                <div class="pm-card-body">
                    <div class="row g-3">
                        <div class="col-md-6 col-12">
                            <label class="form-label required">Unit / UOM</label>
                            <select name="base_uom_id" id="productBaseUomSelect"
                                class="form-select uom-select @error('base_uom_id') is-invalid @enderror" required>
                                <option value="">Select Unit</option>
                                @foreach($uoms as $u)
                                    <option value="{{ $u->id }}"
                                        data-uom-code="{{ $u->uom_code }}"
                                        data-uom-symbol="{{ $u->symbol }}"
                                        data-uom-precision="{{ $u->decimal_precision ?? 2 }}"
                                        {{ (string) $selectedBaseUomId === (string) $u->id ? 'selected' : '' }}>
                                        {{ $u->display_label }}@if($u->status !== 'Active') (Inactive)@endif
                                    </option>
                                @endforeach
                            </select>
                            @error('base_uom_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6 col-12">
                            <label class="form-label">HSN Number</label>
                            <input type="text" name="hsn_code"
                                class="form-control @error('hsn_code') is-invalid @enderror"
                                value="{{ old('hsn_code', $isEdit ? $product->hsn_code : '') }}"
                                placeholder="e.g. 13021990">
                            @error('hsn_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6 col-12">
                            <label class="form-label">
                                SKU
                                @if(!$isEdit)
                                    <span class="text-success fw-normal text-lowercase pm-hint">(keep blank, it autogenerates)</span>
                                @endif
                            </label>
                            @if($isEdit)
                                <input type="text" class="form-control" value="{{ $product->product_code }}" readonly disabled>
                            @else
                                <input type="text" name="product_code"
                                    class="form-control @error('product_code') is-invalid @enderror"
                                    value="{{ old('product_code') }}" placeholder="SKU">
                                @error('product_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @endif
                        </div>

                        <div class="col-md-6 col-12">
                            <label class="form-label">Part Number</label>
                            <input type="text" name="part_number"
                                class="form-control @error('part_number') is-invalid @enderror"
                                value="{{ old('part_number', $isEdit ? ($product->part_number ?? '0') : '0') }}"
                                placeholder="0">
                            @error('part_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6 col-12">
                            <label class="form-label">Minimum Order Quantity (MOQ)</label>
                            <div class="input-group pm-unit-group">
                                <input type="number" step="0.0001" min="0" name="moq" id="productMoqInput"
                                    class="form-control @error('moq') is-invalid @enderror"
                                    value="{{ old('moq', $moqDefault) }}" placeholder="0">
                                <span class="input-group-text pm-uom-suffix">{{ $uomCodeLabel }}</span>
                            </div>
                            @error('moq')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6 col-12">
                            <label class="form-label required">Minimum Order Alert Quantity</label>
                            <div class="input-group pm-unit-group">
                                <input type="number" step="0.0001" min="0" name="min_stock" id="productMinStockInput"
                                    class="form-control @error('min_stock') is-invalid @enderror"
                                    value="{{ old('min_stock', $minStockDefault) }}" required placeholder="0">
                                <span class="input-group-text pm-uom-suffix">{{ $uomCodeLabel }}</span>
                            </div>
                            @error('min_stock')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </section>
        </div>

        {{-- ============================================================== --}}
        {{-- MIDDLE ROW: Card 3 (Full Width)                                --}}
        {{-- ============================================================== --}}
        <div class="col-12">
            <section class="pm-card w-100">
                <div class="pm-card-header">
                    <i class="bi bi-layers pm-card-icon"></i>
                    <h6 class="pm-card-title">3. Opening Stock &amp; Lot Details</h6>
                </div>
                <div class="pm-card-body">
                    @if(!$isEdit)
                        <div class="pm-opening-toolbar">
                            <div class="pm-switch-inline">
                                <span class="pm-inline-label">Opening Stock Available?</span>
                                <input type="hidden" name="opening_stock_available" value="0">
                                <div class="form-check form-switch pm-switch-wrap mb-0">
                                    <input class="form-check-input pm-switch-input" type="checkbox"
                                        name="opening_stock_available" value="1" id="openingStockAvailableToggle"
                                        {{ $openingStockAvailable ? 'checked' : '' }}>
                                    <label class="form-check-label pm-switch-state" for="openingStockAvailableToggle"
                                        id="openingStockAvailableText">{{ $openingStockAvailable ? 'Yes' : 'No' }}</label>
                                </div>
                            </div>

                            <div class="pm-total-stock-pill">
                                <span class="pm-total-stock-label">Total Opening Stock Quantity:</span>
                                <span class="pm-total-stock-value">
                                    <span id="openingStockTotalQty">{{ number_format(0, $uomPrecision, '.', '') }}</span>
                                    <span class="pm-uom-suffix-text">{{ $uomCodeLabel }}</span>
                                </span>
                            </div>
                        </div>

                        @error('opening_stock_rows')
                            <div class="alert alert-danger py-2 px-3 small mt-3 mb-0">{{ $message }}</div>
                        @enderror

                        <div id="openingStockRowsWrap" class="mt-3 {{ $openingStockAvailable ? '' : 'd-none' }}">
                            <div class="table-responsive pm-lot-table-wrap">
                                <table class="table pm-lot-table align-middle mb-0" id="openingStockTable">
                                    <thead>
                                        <tr>
                                            <th style="width: 58px;">Sr. No.</th>
                                            <th style="min-width: 140px;">Lot Number <span class="text-danger">*</span></th>
                                            <th style="min-width: 145px;">Lot Quantity <span class="text-danger">*</span></th>
                                            <th style="min-width: 132px;">Manufacturing Date</th>
                                            <th style="min-width: 132px;">Expiry Date</th>
                                            <th style="min-width: 145px;">QC Status</th>
                                            <th style="min-width: 170px;">Warehouse <span class="text-danger">*</span></th>
                                            <th style="min-width: 170px;">Storage Location <span class="text-danger">*</span></th>
                                            <th style="width: 88px;" class="text-center">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="openingStockTbody">
                                        @foreach($openingRows as $rIdx => $row)
                                            @php
                                                $rWhId = (int) ($row['warehouse_id'] ?? 0);
                                                $whInfo = $rWhId && isset($whMapData[$rWhId]) ? $whMapData[$rWhId] : null;
                                                $whDetailed = $whInfo ? (bool) $whInfo['detailed_location_tracking'] : false;
                                                $whLocs = $whInfo ? $whInfo['locations'] : [];
                                                $rQc = $row['qc_status'] ?? 'QC Approved';
                                            @endphp
                                            <tr class="pm-lot-row" data-row-idx="{{ $rIdx }}">
                                                <td class="text-center pm-lot-sr fw-semibold text-muted">{{ $rIdx + 1 }}</td>
                                                <td>
                                                    <input type="text"
                                                        name="opening_stock_rows[{{ $rIdx }}][lot_number]"
                                                        class="form-control form-control-sm pm-lot-number @error("opening_stock_rows.{$rIdx}.lot_number") is-invalid @enderror"
                                                        value="{{ $row['lot_number'] ?? '' }}"
                                                        placeholder="LOT-001">
                                                    @error("opening_stock_rows.{$rIdx}.lot_number")
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <div class="input-group input-group-sm pm-unit-group">
                                                        <input type="number" step="{{ \App\Models\Uom::stepForPrecision($uomPrecision) }}" min="0.0001"
                                                            name="opening_stock_rows[{{ $rIdx }}][quantity]"
                                                            data-uom-qty
                                                            class="form-control form-control-sm pm-lot-qty @error("opening_stock_rows.{$rIdx}.quantity") is-invalid @enderror"
                                                            value="{{ $row['quantity'] ?? '' }}"
                                                            placeholder="0.00">
                                                        <span class="input-group-text pm-uom-suffix">{{ $uomCodeLabel }}</span>
                                                    </div>
                                                    @error("opening_stock_rows.{$rIdx}.quantity")
                                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <input type="date"
                                                        name="opening_stock_rows[{{ $rIdx }}][mfg_date]"
                                                        class="form-control form-control-sm pm-lot-mfg @error("opening_stock_rows.{$rIdx}.mfg_date") is-invalid @enderror"
                                                        value="{{ $row['mfg_date'] ?? '' }}">
                                                    @error("opening_stock_rows.{$rIdx}.mfg_date")
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <input type="date"
                                                        name="opening_stock_rows[{{ $rIdx }}][expiry_date]"
                                                        class="form-control form-control-sm pm-lot-exp @error("opening_stock_rows.{$rIdx}.expiry_date") is-invalid @enderror"
                                                        value="{{ $row['expiry_date'] ?? '' }}">
                                                    @error("opening_stock_rows.{$rIdx}.expiry_date")
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <select name="opening_stock_rows[{{ $rIdx }}][qc_status]"
                                                        class="form-select form-select-sm pm-lot-qc @error("opening_stock_rows.{$rIdx}.qc_status") is-invalid @enderror">
                                                        @foreach($qcStatusOptions as $qcOpt)
                                                            <option value="{{ $qcOpt }}" {{ $rQc === $qcOpt ? 'selected' : '' }}>{{ $qcOpt }}</option>
                                                        @endforeach
                                                    </select>
                                                    @error("opening_stock_rows.{$rIdx}.qc_status")
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <select name="opening_stock_rows[{{ $rIdx }}][warehouse_id]"
                                                        class="form-select form-select-sm pm-lot-wh @error("opening_stock_rows.{$rIdx}.warehouse_id") is-invalid @enderror">
                                                        <option value="">Select Warehouse</option>
                                                        @foreach($warehouses as $wh)
                                                            <option value="{{ $wh->id }}" data-is-default="{{ $wh->is_default ? '1' : '0' }}"
                                                                {{ (string) ($row['warehouse_id'] ?? '') === (string) $wh->id ? 'selected' : '' }}>
                                                                {{ $wh->name }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    @error("opening_stock_rows.{$rIdx}.warehouse_id")
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td>
                                                    <select name="opening_stock_rows[{{ $rIdx }}][storage_location_id]"
                                                        class="form-select form-select-sm pm-lot-loc {{ $whDetailed ? '' : 'd-none' }} @error("opening_stock_rows.{$rIdx}.storage_location_id") is-invalid @enderror"
                                                        {{ $whDetailed ? '' : 'disabled' }}>
                                                        <option value="">Select Location</option>
                                                        @foreach($whLocs as $locOpt)
                                                            <option value="{{ $locOpt['id'] }}" {{ (string) ($row['storage_location_id'] ?? '') === (string) $locOpt['id'] ? 'selected' : '' }}>
                                                                {{ $locOpt['label'] }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    <span class="text-muted small pm-lot-loc-na {{ $whDetailed ? 'd-none' : '' }}">Warehouse-level</span>
                                                    @error("opening_stock_rows.{$rIdx}.storage_location_id")
                                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                                    @enderror
                                                </td>
                                                <td class="text-center text-nowrap">
                                                    <div class="d-inline-flex align-items-center gap-1">
                                                        <button type="button" class="btn btn-sm btn-icon pm-focus-lot-btn" title="Edit Lot">
                                                            <i class="bi bi-pencil"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-icon pm-dup-lot-btn" title="Duplicate Row">
                                                            <i class="bi bi-files"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-icon btn-action-delete pm-remove-lot-btn" title="Remove Lot">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                                <div class="d-flex align-items-center gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-success pm-add-lot-btn" id="addOpeningLotRowBtn">
                                        <i class="bi bi-plus-lg me-1"></i> Add Lot
                                    </button>
                                    <span class="text-muted small">Leave Lot Number blank to auto-generate on save.</span>
                                </div>
                            </div>
                        </div>

                        <template id="openingStockRowTemplate">
                            <tr class="pm-lot-row" data-row-idx="__IDX__">
                                <td class="text-center pm-lot-sr fw-semibold text-muted">1</td>
                                <td>
                                    <input type="text" name="opening_stock_rows[__IDX__][lot_number]"
                                        class="form-control form-control-sm pm-lot-number" placeholder="LOT-001">
                                </td>
                                <td>
                                    <div class="input-group input-group-sm pm-unit-group">
                                        <input type="number" step="{{ \App\Models\Uom::stepForPrecision($uomPrecision) }}" min="0.0001"
                                            name="opening_stock_rows[__IDX__][quantity]" data-uom-qty
                                            class="form-control form-control-sm pm-lot-qty" placeholder="0.00">
                                        <span class="input-group-text pm-uom-suffix">{{ $uomCodeLabel }}</span>
                                    </div>
                                </td>
                                <td>
                                    <input type="date" name="opening_stock_rows[__IDX__][mfg_date]"
                                        class="form-control form-control-sm pm-lot-mfg">
                                </td>
                                <td>
                                    <input type="date" name="opening_stock_rows[__IDX__][expiry_date]"
                                        class="form-control form-control-sm pm-lot-exp">
                                </td>
                                <td>
                                    <select name="opening_stock_rows[__IDX__][qc_status]"
                                        class="form-select form-select-sm pm-lot-qc">
                                        @foreach($qcStatusOptions as $qcOpt)
                                            <option value="{{ $qcOpt }}">{{ $qcOpt }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <select name="opening_stock_rows[__IDX__][warehouse_id]"
                                        class="form-select form-select-sm pm-lot-wh">
                                        <option value="">Select Warehouse</option>
                                        @foreach($warehouses as $wh)
                                            <option value="{{ $wh->id }}" data-is-default="{{ $wh->is_default ? '1' : '0' }}">{{ $wh->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <select name="opening_stock_rows[__IDX__][storage_location_id]"
                                        class="form-select form-select-sm pm-lot-loc d-none" disabled>
                                        <option value="">Select Location</option>
                                    </select>
                                    <span class="text-muted small pm-lot-loc-na">Warehouse-level</span>
                                </td>
                                <td class="text-center text-nowrap">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <button type="button" class="btn btn-sm btn-icon pm-focus-lot-btn" title="Edit Lot">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-icon pm-dup-lot-btn" title="Duplicate Row">
                                            <i class="bi bi-files"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-icon btn-action-delete pm-remove-lot-btn" title="Remove Lot">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    @else
                        {{-- Edit Mode: Strictly Read-Only Stock Summary & Lots --}}
                        @php
                            $existingLots = $product->stockLots->sortBy('id')->values();
                        @endphp
                        <div class="pm-opening-toolbar mb-3">
                            <div class="d-flex align-items-center gap-2 text-muted small">
                                <i class="bi bi-lock-fill text-success"></i>
                                <span class="fw-semibold text-dark">Opening &amp; Current Stock (Read-Only):</span>
                                <span>Use Stock Adjustment to change stock.</span>
                            </div>
                            <div class="pm-total-stock-pill">
                                <span class="pm-total-stock-label">Current Available Stock:</span>
                                <span class="pm-total-stock-value">
                                    {{ number_format((float) ($currentStockQty ?? 0), $uomPrecision, '.', '') }}
                                    {{ $uomCodeLabel }}
                                </span>
                            </div>
                        </div>

                        @if($existingLots->isNotEmpty())
                            <div class="table-responsive pm-lot-table-wrap">
                                <table class="table pm-lot-table align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th style="width: 58px;">Sr. No.</th>
                                            <th>Lot Number</th>
                                            <th>Received Qty</th>
                                            <th>Available Qty</th>
                                            <th>Manufacturing Date</th>
                                            <th>Expiry Date</th>
                                            <th>QC Status</th>
                                            <th>Warehouse</th>
                                            <th>Storage Location</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($existingLots as $idx => $lot)
                                            <tr>
                                                <td class="text-center text-muted">{{ $idx + 1 }}</td>
                                                <td class="fw-semibold text-dark">{{ $lot->lot_number }}</td>
                                                <td>{{ number_format((float) $lot->received_qty, $uomPrecision, '.', '') }} {{ $uomCodeLabel }}</td>
                                                <td class="fw-semibold text-success">{{ number_format((float) $lot->available_qty, $uomPrecision, '.', '') }} {{ $uomCodeLabel }}</td>
                                                <td>{{ $lot->mfg_date ? $lot->mfg_date->format('d-m-Y') : '-' }}</td>
                                                <td>{{ $lot->expiry_date ? $lot->expiry_date->format('d-m-Y') : '-' }}</td>
                                                <td>
                                                    <span class="badge bg-light text-dark border">{{ $lot->qc_status ?: '-' }}</span>
                                                </td>
                                                <td>{{ $lot->warehouse?->name ?? '-' }}</td>
                                                <td>{{ $lot->storageLocation ? ($lot->storageLocation->location_code . ' - ' . $lot->storageLocation->name) : 'Warehouse-level' }}</td>
                                                <td>
                                                    <span class="badge-status badge-status-{{ strtolower($lot->status) === 'active' ? 'active' : 'inactive' }}">{{ $lot->status }}</span>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="pm-empty-lots-note">
                                <i class="bi bi-info-circle me-1"></i> No stock lots recorded yet. Use Stock Adjustment to change stock.
                            </div>
                        @endif
                    @endif
                </div>
            </section>
        </div>

        {{-- ============================================================== --}}
        {{-- THIRD ROW: Card 4 & Card 5 (Equal 2-Column)                    --}}
        {{-- ============================================================== --}}
        <div class="col-lg-6 col-12 d-flex">
            <section class="pm-card w-100">
                <div class="pm-card-header">
                    <i class="bi bi-cart pm-card-icon"></i>
                    <h6 class="pm-card-title">4. Sales &amp; Tax Information</h6>
                </div>
                <div class="pm-card-body">
                    <div class="row g-3">
                        <div class="col-md-4 col-12">
                            <label class="form-label required d-block">Saleable</label>
                            <input type="hidden" name="is_saleable" value="0">
                            <div class="form-check form-switch pm-switch-wrap pt-1">
                                <input class="form-check-input pm-switch-input" type="checkbox"
                                    name="is_saleable" value="1" id="prodSaleable"
                                    {{ $currentSaleable ? 'checked' : '' }}>
                                <label class="form-check-label pm-switch-state" for="prodSaleable" id="prodSaleableText">
                                    {{ $currentSaleable ? 'Yes' : 'No' }}
                                </label>
                            </div>
                        </div>

                        <div class="col-md-4 col-12">
                            <label class="form-label required">Purchase Price</label>
                            <div class="input-group pm-unit-group">
                                <span class="input-group-text">₹</span>
                                <input type="number" step="0.01" min="0" name="purchase_price"
                                    class="form-control @error('purchase_price') is-invalid @enderror"
                                    value="{{ old('purchase_price', $isEdit ? number_format((float) ($product->purchase_price ?? 0), 2, '.', '') : '') }}"
                                    required placeholder="0.00">
                            </div>
                            @error('purchase_price')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-4 col-12">
                            <label class="form-label required">Selling Price</label>
                            <div class="input-group pm-unit-group">
                                <span class="input-group-text">₹</span>
                                <input type="number" step="0.01" min="0" name="selling_price"
                                    class="form-control @error('selling_price') is-invalid @enderror"
                                    value="{{ old('selling_price', $isEdit ? number_format((float) ($product->selling_price ?? 0), 2, '.', '') : '') }}"
                                    required placeholder="0.00">
                            </div>
                            @error('selling_price')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-3 col-6">
                            <label class="form-label required d-block">GST Applicable</label>
                            <input type="hidden" name="gst_applicable" value="0">
                            <div class="form-check form-switch pm-switch-wrap pt-1">
                                <input class="form-check-input pm-switch-input" type="checkbox"
                                    name="gst_applicable" value="1" id="prodGstApplicable"
                                    {{ $currentGstApplicable ? 'checked' : '' }}>
                                <label class="form-check-label pm-switch-state" for="prodGstApplicable" id="prodGstApplicableText">
                                    {{ $currentGstApplicable ? 'Yes' : 'No' }}
                                </label>
                            </div>
                            @error('gst_applicable')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-3 col-6">
                            <label class="form-label required" id="prodGstRateLabel">GST Rate</label>
                            <input type="hidden" name="gst_rate" id="prodGstRateHidden" value="0" {{ $currentGstApplicable ? 'disabled' : '' }}>
                            <select name="gst_rate" id="prodGstRateSelect"
                                class="form-select @error('gst_rate') is-invalid @enderror"
                                {{ $currentGstApplicable ? 'required' : 'disabled' }}>
                                <option value="">Select GST %</option>
                                @foreach($gstOptions as $gst)
                                    <option value="{{ $gst }}" {{ (string) ($currentGstApplicable ? $currentGst : '0') === (string) $gst ? 'selected' : '' }}>{{ $gst }}%</option>
                                @endforeach
                            </select>
                            @error('gst_rate')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-3 col-6">
                            <label class="form-label d-block">Cess Applicable</label>
                            <input type="hidden" name="cess_applicable" value="0">
                            <div class="form-check form-switch pm-switch-wrap pt-1">
                                <input class="form-check-input pm-switch-input" type="checkbox"
                                    name="cess_applicable" value="1" id="prodCessApplicable"
                                    {{ ($currentGstApplicable && $currentCessApplicable) ? 'checked' : '' }}
                                    {{ $currentGstApplicable ? '' : 'disabled' }}>
                                <label class="form-check-label pm-switch-state" for="prodCessApplicable" id="prodCessApplicableText">
                                    {{ ($currentGstApplicable && $currentCessApplicable) ? 'Yes' : 'No' }}
                                </label>
                            </div>
                            @error('cess_applicable')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-3 col-6">
                            <label class="form-label" id="prodCessRateLabel">Cess Rate</label>
                            <div class="input-group pm-unit-group">
                                <input type="number" step="0.01" min="0" max="100" name="cess_rate" id="prodCessRateInput"
                                    class="form-control @error('cess_rate') is-invalid @enderror"
                                    value="{{ ($currentGstApplicable && $currentCessApplicable) ? $currentCessRate : '' }}"
                                    placeholder="0.00"
                                    {{ ($currentGstApplicable && $currentCessApplicable) ? 'required' : 'disabled' }}>
                                <span class="input-group-text">%</span>
                            </div>
                            @error('cess_rate')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div class="col-lg-6 col-12 d-flex">
            <section class="pm-card w-100">
                <div class="pm-card-header">
                    <i class="bi bi-geo-alt pm-card-icon"></i>
                    <h6 class="pm-card-title">5. Storage &amp; Location Mapping</h6>
                </div>
                <div class="pm-card-body">
                    <div class="row g-3">
                        <div class="col-md-6 col-12">
                            <label class="form-label">Default Warehouse</label>
                            <select name="default_warehouse_id" id="productDefaultWarehouseSelect"
                                class="form-select @error('default_warehouse_id') is-invalid @enderror">
                                <option value="">Select Default Warehouse</option>
                                @foreach($warehouses as $wh)
                                    <option value="{{ $wh->id }}" data-wh-type="{{ $wh->type }}"
                                        {{ (string) $currentDefaultWhId === (string) $wh->id ? 'selected' : '' }}>
                                        {{ $wh->name }} ({{ $wh->type }})
                                    </option>
                                @endforeach
                                @if($isEdit && $product->defaultWarehouse && !$warehouses->contains('id', $product->defaultWarehouse->id))
                                    <option value="{{ $product->defaultWarehouse->id }}" selected>
                                        {{ $product->defaultWarehouse->name }} (Inactive)
                                    </option>
                                @endif
                            </select>
                            @error('default_warehouse_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6 col-12">
                            <label class="form-label required">Default Storage Location / Rack</label>
                            <input type="hidden" name="default_storage_location_id" id="productDefaultStorageLocationId"
                                value="{{ $currentDefaultLocId }}">
                            <select name="rack_number" id="productRackNumberSelect"
                                class="form-select @error('rack_number') is-invalid @enderror"
                                data-searchable="1" required>
                                <option value="">Select Rack Number</option>
                                @foreach($rackList as $rackLoc)
                                    @php
                                        $rackLabel = $rackLoc->location_code
                                            . ($rackLoc->rack_no ? ' (' . $rackLoc->rack_no . ')' : '')
                                            . ' — ' . $rackLoc->name
                                            . ($rackLoc->warehouse ? ' [' . $rackLoc->warehouse->name . ']' : '');
                                    @endphp
                                    <option value="{{ $rackLoc->location_code }}"
                                        data-storage-location-id="{{ $rackLoc->id }}"
                                        data-warehouse-id="{{ $rackLoc->warehouse_id }}"
                                        data-inventory-storage="{{ $rackLoc->is_inventory_storage ? '1' : '0' }}"
                                        {{ $currentRack === (string) $rackLoc->location_code ? 'selected' : '' }}>
                                        {{ $rackLabel }}
                                    </option>
                                @endforeach
                                @if($currentRack !== '' && !$rackMatched)
                                    <option value="{{ $currentRack }}" selected>
                                        {{ $currentRack === '0' ? '0 (Legacy / Unassigned)' : $currentRack . ' (Legacy)' }}
                                    </option>
                                @endif
                            </select>
                            @error('rack_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">Storage Instructions</label>
                            <textarea name="storage_instructions"
                                class="form-control @error('storage_instructions') is-invalid @enderror"
                                rows="2" placeholder="Store in a cool, dry place. Keep away from direct sunlight and moisture.">{{ old('storage_instructions', $isEdit ? $product->storage_instructions : '') }}</textarea>
                            @error('storage_instructions')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </section>
        </div>

        {{-- ============================================================== --}}
        {{-- BOTTOM ROW: Card 6 & Card 7 (Equal 2-Column)                   --}}
        {{-- ============================================================== --}}
        <div class="col-lg-6 col-12 d-flex">
            <section class="pm-card w-100">
                <div class="pm-card-header">
                    <i class="bi bi-shield-check pm-card-icon"></i>
                    <h6 class="pm-card-title">6. Quality &amp; Shelf-Life Settings</h6>
                </div>
                <div class="pm-card-body">
                    <div class="row g-3">
                        <div class="col-md-6 col-12">
                            <div class="pm-policy-list">
                                <div class="pm-policy-row">
                                    <input type="hidden" name="batch_tracking" value="0">
                                    <label class="pm-policy-label required" for="batchTrack">Batch Tracking Required</label>
                                    <div class="form-check form-switch pm-switch-wrap mb-0">
                                        <input class="form-check-input pm-switch-input" type="checkbox"
                                            name="batch_tracking" value="1" id="batchTrack"
                                            {{ $currentBatchTracking ? 'checked' : '' }}>
                                        <label class="form-check-label pm-switch-state" for="batchTrack" id="batchTrackText">
                                            {{ $currentBatchTracking ? 'Yes' : 'No' }}
                                        </label>
                                    </div>
                                </div>

                                <div class="pm-policy-row">
                                    <input type="hidden" name="qc_required" value="0">
                                    <label class="pm-policy-label required" for="qcReq">Mandatory QC Testing</label>
                                    <div class="form-check form-switch pm-switch-wrap mb-0">
                                        <input class="form-check-input pm-switch-input" type="checkbox"
                                            name="qc_required" value="1" id="qcReq"
                                            {{ $currentQcRequired ? 'checked' : '' }}>
                                        <label class="form-check-label pm-switch-state" for="qcReq" id="qcReqText">
                                            {{ $currentQcRequired ? 'Yes' : 'No' }}
                                        </label>
                                    </div>
                                </div>

                                <div class="pm-policy-row">
                                    <input type="hidden" name="manufacturing_date_required" value="0">
                                    <label class="pm-policy-label required" for="mfgReq">Manufacturing Date Required</label>
                                    <div class="form-check form-switch pm-switch-wrap mb-0">
                                        <input class="form-check-input pm-switch-input" type="checkbox"
                                            name="manufacturing_date_required" value="1" id="mfgReq"
                                            {{ $currentMfgRequired ? 'checked' : '' }}>
                                        <label class="form-check-label pm-switch-state" for="mfgReq" id="mfgReqText">
                                            {{ $currentMfgRequired ? 'Yes' : 'No' }}
                                        </label>
                                    </div>
                                </div>

                                <div class="pm-policy-row">
                                    <input type="hidden" name="expiry_date_required" value="0">
                                    <label class="pm-policy-label required" for="expReq">Expiry Date Required</label>
                                    <div class="form-check form-switch pm-switch-wrap mb-0">
                                        <input class="form-check-input pm-switch-input" type="checkbox"
                                            name="expiry_date_required" value="1" id="expReq"
                                            {{ $currentExpRequired ? 'checked' : '' }}>
                                        <label class="form-check-label pm-switch-state" for="expReq" id="expReqText">
                                            {{ $currentExpRequired ? 'Yes' : 'No' }}
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6 col-12">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label required d-block">Shelf Life Applicable</label>
                                    <input type="hidden" name="shelf_life_applicable" value="0">
                                    <div class="form-check form-switch pm-switch-wrap pt-1">
                                        <input class="form-check-input pm-switch-input" type="checkbox"
                                            name="shelf_life_applicable" value="1" id="prodShelfLifeApplicable"
                                            {{ $currentShelfApplicable ? 'checked' : '' }}>
                                        <label class="form-check-label pm-switch-state" for="prodShelfLifeApplicable" id="prodShelfLifeAppText">
                                            {{ $currentShelfApplicable ? 'Yes' : 'No' }}
                                        </label>
                                    </div>
                                    @error('shelf_life_applicable')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </div>

                                <div class="col-6">
                                    <label class="form-label required" id="prodShelfLifeLabel">Shelf Life</label>
                                    <input type="number" min="1" step="1" name="shelf_life" id="prodShelfLifeInput"
                                        class="form-control @error('shelf_life') is-invalid @enderror"
                                        value="{{ $currentShelfApplicable ? $currentShelfLife : '' }}"
                                        placeholder="e.g. 24"
                                        {{ $currentShelfApplicable ? 'required' : 'disabled' }}>
                                    @error('shelf_life')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>

                                <div class="col-6">
                                    <label class="form-label required" id="prodShelfLifeUnitLabel">Shelf Life Unit</label>
                                    <input type="hidden" name="shelf_life_unit" id="prodShelfLifeUnitHidden"
                                        value="{{ $currentShelfUnit }}" {{ $currentShelfApplicable ? 'disabled' : '' }}>
                                    <select name="shelf_life_unit" id="prodShelfLifeUnitSelect"
                                        class="form-select @error('shelf_life_unit') is-invalid @enderror"
                                        {{ $currentShelfApplicable ? 'required' : 'disabled' }}>
                                        @foreach($shelfLifeUnits as $unitOpt)
                                            <option value="{{ $unitOpt }}" {{ $currentShelfUnit === $unitOpt ? 'selected' : '' }}>{{ $unitOpt }}</option>
                                        @endforeach
                                    </select>
                                    @error('shelf_life_unit')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div class="col-lg-6 col-12 d-flex">
            <section class="pm-card w-100">
                <div class="pm-card-header">
                    <i class="bi bi-gear pm-card-icon"></i>
                    <h6 class="pm-card-title">7. More Options</h6>
                </div>
                <div class="pm-card-body">
                    <div class="row g-3">
                        <div class="col-md-6 col-12">
                            <label class="form-label">
                                Alternate UOM
                                <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip"
                                    title="Optional secondary unit of measure. 1 Alternate UOM = Conversion Factor × Base UOM."></i>
                            </label>
                            <select name="alternate_uom_id"
                                class="form-select @error('alternate_uom_id') is-invalid @enderror">
                                <option value="">Select</option>
                                @foreach($allUoms ?? $uoms as $au)
                                    <option value="{{ $au->id }}" {{ (string) old('alternate_uom_id', $isEdit ? $product->alternate_uom_id : '') === (string) $au->id ? 'selected' : '' }}>
                                        {{ $au->display_label }}@if($au->status !== 'Active') (Inactive)@endif
                                    </option>
                                @endforeach
                            </select>
                            @error('alternate_uom_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6 col-12">
                            <label class="form-label">Conversion Factor</label>
                            <input type="number" step="0.0001" min="0.0001" name="conversion_factor"
                                class="form-control @error('conversion_factor') is-invalid @enderror"
                                value="{{ old('conversion_factor', $isEdit ? $product->conversion_factor : '') }}"
                                placeholder="1.000">
                            @error('conversion_factor')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label">Additional Remarks</label>
                            <textarea name="remarks"
                                class="form-control @error('remarks') is-invalid @enderror"
                                rows="2" placeholder="Enter additional remarks (if any)">{{ old('remarks', $isEdit ? $product->remarks : '') }}</textarea>
                            @error('remarks')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </section>
        </div>

    </div>
</div>

<script>
(function () {
    const root = document.getElementById('productMasterFormRoot');
    if (!root || root.dataset.pmInit === '1') return;
    root.dataset.pmInit = '1';

    const isEditMode = root.dataset.isEdit === '1';
    const whMap = @json($whMapData);
    const matTypeWhMap = @json($matTypeWhMapData);

    // Initialize tooltips inside modal/page
    if (window.bootstrap && window.bootstrap.Tooltip) {
        root.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
            window.bootstrap.Tooltip.getOrCreateInstance(el);
        });
    }

    const materialTypeSel = root.querySelector('#productMaterialType');
    const statusSel = root.querySelector('#productStatusSelect');
    const statusDot = root.querySelector('#productStatusDot');
    const baseUomSel = root.querySelector('#productBaseUomSelect');

    const defaultWhSel = root.querySelector('#productDefaultWarehouseSelect');
    const rackSel = root.querySelector('#productRackNumberSelect');
    const defaultLocHidden = root.querySelector('#productDefaultStorageLocationId');

    const saleableChk = root.querySelector('#prodSaleable');
    const gstAppChk = root.querySelector('#prodGstApplicable');
    const gstRateSel = root.querySelector('#prodGstRateSelect');
    const gstRateHidden = root.querySelector('#prodGstRateHidden');
    const gstRateLabel = root.querySelector('#prodGstRateLabel');
    const cessAppChk = root.querySelector('#prodCessApplicable');
    const cessRateInp = root.querySelector('#prodCessRateInput');
    const cessRateLabel = root.querySelector('#prodCessRateLabel');

    const batchChk = root.querySelector('#batchTrack');
    const qcChk = root.querySelector('#qcReq');
    const mfgReqChk = root.querySelector('#mfgReq');
    const expReqChk = root.querySelector('#expReq');

    const shelfAppChk = root.querySelector('#prodShelfLifeApplicable');
    const shelfLifeInp = root.querySelector('#prodShelfLifeInput');
    const shelfLifeLabel = root.querySelector('#prodShelfLifeLabel');
    const shelfUnitSel = root.querySelector('#prodShelfLifeUnitSelect');
    const shelfUnitHidden = root.querySelector('#prodShelfLifeUnitHidden');
    const shelfUnitLabel = root.querySelector('#prodShelfLifeUnitLabel');

    const openingToggle = root.querySelector('#openingStockAvailableToggle');
    const openingWrap = root.querySelector('#openingStockRowsWrap');
    const openingTbody = root.querySelector('#openingStockTbody');
    const openingTpl = root.querySelector('#openingStockRowTemplate');
    const addLotBtn = root.querySelector('#addOpeningLotRowBtn');
    const openingTotalEl = root.querySelector('#openingStockTotalQty');

    function syncSwitchText(checkbox, labelId) {
        if (!checkbox) return;
        const lbl = root.querySelector('#' + labelId);
        if (!lbl) return;
        lbl.textContent = checkbox.checked ? 'Yes' : 'No';
        lbl.classList.toggle('is-yes', checkbox.checked);
        lbl.classList.toggle('is-no', !checkbox.checked);
    }

    function syncAllSwitchTexts() {
        syncSwitchText(saleableChk, 'prodSaleableText');
        syncSwitchText(gstAppChk, 'prodGstApplicableText');
        syncSwitchText(cessAppChk, 'prodCessApplicableText');
        syncSwitchText(openingToggle, 'openingStockAvailableText');
        syncSwitchText(batchChk, 'batchTrackText');
        syncSwitchText(qcChk, 'qcReqText');
        syncSwitchText(mfgReqChk, 'mfgReqText');
        syncSwitchText(expReqChk, 'expReqText');
        syncSwitchText(shelfAppChk, 'prodShelfLifeAppText');
    }

    function syncStatusDot() {
        if (!statusSel || !statusDot) return;
        const isInactive = statusSel.value === 'Inactive';
        statusDot.classList.toggle('is-active', !isInactive);
        statusDot.classList.toggle('is-inactive', isInactive);
    }

    function getSelectedUomMeta() {
        if (!baseUomSel || baseUomSel.selectedIndex < 0) {
            return { code: 'UNIT', precision: 2 };
        }
        const opt = baseUomSel.options[baseUomSel.selectedIndex];
        const code = (opt && opt.value && opt.dataset.uomCode) ? opt.dataset.uomCode : 'UNIT';
        const rawPrec = opt ? parseInt(opt.dataset.uomPrecision || '2', 10) : 2;
        const precision = isNaN(rawPrec) ? 2 : Math.max(0, Math.min(4, rawPrec));
        return { code, precision };
    }

    function stepForPrecision(precision) {
        return precision === 0 ? '1' : ('0.' + '0'.repeat(precision - 1) + '1');
    }

    function syncUomSuffixesAndStep() {
        const meta = getSelectedUomMeta();
        root.querySelectorAll('.pm-uom-suffix').forEach(el => {
            el.textContent = meta.code;
        });
        root.querySelectorAll('.pm-uom-suffix-text').forEach(el => {
            el.textContent = meta.code;
        });
        const step = stepForPrecision(meta.precision);
        root.querySelectorAll('.pm-lot-qty').forEach(inp => {
            inp.setAttribute('step', step);
            inp.dataset.activeUomPrecision = String(meta.precision);
        });
        recalcOpeningTotal();
    }

    function syncGstAndCess() {
        if (!gstAppChk) return;
        const gstOn = gstAppChk.checked;
        if (gstRateSel) {
            gstRateSel.disabled = !gstOn;
            gstRateSel.required = gstOn;
            if (!gstOn) {
                gstRateSel.value = '0';
            }
        }
        if (gstRateHidden) {
            gstRateHidden.disabled = gstOn;
            gstRateHidden.value = '0';
        }
        if (gstRateLabel) {
            gstRateLabel.classList.toggle('required', gstOn);
        }

        if (cessAppChk) {
            if (!gstOn) {
                cessAppChk.checked = false;
            }
            cessAppChk.disabled = !gstOn;
        }

        const cessOn = gstOn && Boolean(cessAppChk && cessAppChk.checked);
        if (cessRateInp) {
            cessRateInp.disabled = !cessOn;
            cessRateInp.required = cessOn;
            if (!cessOn) {
                cessRateInp.value = '';
            }
        }
        if (cessRateLabel) {
            cessRateLabel.classList.toggle('required', cessOn);
        }

        syncSwitchText(gstAppChk, 'prodGstApplicableText');
        syncSwitchText(cessAppChk, 'prodCessApplicableText');
    }

    function syncShelfLifeFields() {
        if (!shelfAppChk) return;
        const on = shelfAppChk.checked;
        if (shelfLifeInp) {
            shelfLifeInp.disabled = !on;
            shelfLifeInp.required = on;
            if (!on) {
                shelfLifeInp.value = '';
            }
        }
        if (shelfUnitSel) {
            shelfUnitSel.disabled = !on;
            shelfUnitSel.required = on;
        }
        if (shelfUnitHidden) {
            shelfUnitHidden.disabled = on;
            shelfUnitHidden.value = shelfUnitSel ? (shelfUnitSel.value || 'Months') : 'Months';
        }
        if (shelfLifeLabel) {
            shelfLifeLabel.classList.toggle('required', on);
        }
        if (shelfUnitLabel) {
            shelfUnitLabel.classList.toggle('required', on);
        }
        syncSwitchText(shelfAppChk, 'prodShelfLifeAppText');
    }

    function computeExpiryDateStr(mfgDateStr) {
        if (!mfgDateStr || !shelfAppChk || !shelfAppChk.checked) return '';
        const val = parseInt(shelfLifeInp?.value || '0', 10);
        if (isNaN(val) || val <= 0) return '';
        const parts = mfgDateStr.split('-').map(Number);
        if (parts.length !== 3 || parts.some(isNaN)) return '';
        const [y, m, d] = parts;
        const unit = shelfUnitSel ? (shelfUnitSel.value || 'Months') : 'Months';

        let targetYear = y;
        let targetMonth = m - 1;
        let targetDay = d;

        if (unit === 'Days') {
            const dt = new Date(Date.UTC(y, m - 1, d));
            dt.setUTCDate(dt.getUTCDate() + val);
            return dt.toISOString().slice(0, 10);
        }

        if (unit === 'Years') {
            targetYear += val;
        } else {
            const totalMonths = targetMonth + val;
            targetYear += Math.floor(totalMonths / 12);
            targetMonth = totalMonths % 12;
        }

        const lastDayOfTargetMonth = new Date(Date.UTC(targetYear, targetMonth + 1, 0)).getUTCDate();
        targetDay = Math.min(targetDay, lastDayOfTargetMonth);
        const dt = new Date(Date.UTC(targetYear, targetMonth, targetDay));
        return dt.toISOString().slice(0, 10);
    }

    function recalcAllAutoExpiryDates() {
        if (!openingTbody) return;
        openingTbody.querySelectorAll('.pm-lot-row').forEach(function (row) {
            const mfgInp = row.querySelector('.pm-lot-mfg');
            const expInp = row.querySelector('.pm-lot-exp');
            if (!mfgInp || !expInp || !mfgInp.value) return;
            if (expInp.value === '' || expInp.dataset.autoCalculated === '1') {
                const computed = computeExpiryDateStr(mfgInp.value);
                if (computed) {
                    expInp.value = computed;
                    expInp.dataset.autoCalculated = '1';
                }
            }
        });
    }

    function syncDefaultStorageLocationHidden() {
        if (!rackSel || !defaultLocHidden) return;
        const opt = rackSel.selectedIndex >= 0 ? rackSel.options[rackSel.selectedIndex] : null;
        defaultLocHidden.value = (opt && opt.dataset && opt.dataset.storageLocationId)
            ? opt.dataset.storageLocationId
            : '';
    }

    function resolvePreferredWarehouseId() {
        if (defaultWhSel && defaultWhSel.value) {
            return String(defaultWhSel.value);
        }
        const mType = materialTypeSel ? materialTypeSel.value : '';
        if (mType && matTypeWhMap[mType]) {
            return String(matTypeWhMap[mType]);
        }
        if (defaultWhSel) {
            const firstOpt = Array.from(defaultWhSel.options).find(o => o.value !== '');
            if (firstOpt) return String(firstOpt.value);
        }
        return '';
    }

    function recalcOpeningTotal() {
        if (!openingTotalEl) return;
        const meta = getSelectedUomMeta();
        if (!openingToggle || !openingToggle.checked || !openingTbody) {
            openingTotalEl.textContent = (0).toFixed(meta.precision);
            return;
        }
        let sum = 0;
        openingTbody.querySelectorAll('.pm-lot-qty').forEach(function (inp) {
            const v = parseFloat(inp.value || '0');
            if (!isNaN(v) && v > 0) {
                sum += v;
            }
        });
        openingTotalEl.textContent = sum.toFixed(meta.precision);
    }

    function reindexLotRows() {
        if (!openingTbody) return;
        openingTbody.querySelectorAll('.pm-lot-row').forEach(function (row, i) {
            const srEl = row.querySelector('.pm-lot-sr');
            if (srEl) srEl.textContent = String(i + 1);
        });
    }

    function syncRowLocations(row, preferredLocId) {
        if (!row) return;
        const whSel = row.querySelector('.pm-lot-wh');
        const locSel = row.querySelector('.pm-lot-loc');
        const locNa = row.querySelector('.pm-lot-loc-na');
        if (!whSel || !locSel) return;

        const whId = whSel.value;
        const info = whMap[whId];
        const prevLoc = preferredLocId || locSel.value || (defaultLocHidden ? defaultLocHidden.value : '');
        const isOpeningOn = openingToggle ? openingToggle.checked : false;

        if (info && info.detailed_location_tracking) {
            locSel.classList.remove('d-none');
            locSel.disabled = !isOpeningOn;
            locSel.required = isOpeningOn;
            if (locNa) locNa.classList.add('d-none');

            locSel.innerHTML = '<option value="">Select Location</option>' +
                (info.locations || []).map(l => `<option value="${l.id}">${l.label}</option>`).join('');

            if (prevLoc && locSel.querySelector(`option[value="${prevLoc}"]`)) {
                locSel.value = String(prevLoc);
            } else if (locSel.options.length > 1) {
                locSel.selectedIndex = 1;
            }
        } else {
            locSel.classList.add('d-none');
            locSel.value = '';
            locSel.disabled = true;
            locSel.required = false;
            if (locNa) locNa.classList.remove('d-none');
        }
    }

    function applyDefaultsToLotRow(row) {
        if (!row) return;
        const whSel = row.querySelector('.pm-lot-wh');
        const qcSel = row.querySelector('.pm-lot-qc');
        if (whSel && !whSel.value) {
            const prefWh = resolvePreferredWarehouseId();
            if (prefWh && whSel.querySelector(`option[value="${prefWh}"]`)) {
                whSel.value = prefWh;
            } else {
                const defOpt = whSel.querySelector('option[data-is-default="1"]')
                    || Array.from(whSel.options).find(o => o.value !== '');
                if (defOpt) {
                    whSel.value = defOpt.value;
                }
            }
        }
        syncRowLocations(row, defaultLocHidden ? defaultLocHidden.value : '');
        if (qcSel && qcSel.dataset.userEdited !== '1') {
            qcSel.value = (qcChk && qcChk.checked) ? 'QC Pending' : 'QC Approved';
        }
    }

    function bindLotRow(row) {
        if (!row || row.dataset.bound === '1') return;
        row.dataset.bound = '1';

        const lotInp = row.querySelector('.pm-lot-number');
        const qtyInp = row.querySelector('.pm-lot-qty');
        const mfgInp = row.querySelector('.pm-lot-mfg');
        const expInp = row.querySelector('.pm-lot-exp');
        const qcSel = row.querySelector('.pm-lot-qc');
        const whSel = row.querySelector('.pm-lot-wh');
        const locSel = row.querySelector('.pm-lot-loc');
        const focusBtn = row.querySelector('.pm-focus-lot-btn');
        const dupBtn = row.querySelector('.pm-dup-lot-btn');
        const remBtn = row.querySelector('.pm-remove-lot-btn');

        if (qtyInp) {
            qtyInp.addEventListener('input', recalcOpeningTotal);
            qtyInp.addEventListener('change', recalcOpeningTotal);
        }
        if (qcSel) {
            qcSel.addEventListener('change', function () {
                qcSel.dataset.userEdited = '1';
            });
        }
        if (whSel) {
            whSel.addEventListener('change', function (e) {
                if (e.isTrusted) {
                    whSel.dataset.userEdited = '1';
                }
                syncRowLocations(row);
            });
        }
        if (locSel) {
            locSel.addEventListener('change', function (e) {
                if (e.isTrusted) {
                    locSel.dataset.userEdited = '1';
                }
            });
        }
        if (mfgInp && expInp) {
            mfgInp.addEventListener('change', function () {
                if (mfgInp.value) {
                    const computed = computeExpiryDateStr(mfgInp.value);
                    if (computed) {
                        expInp.value = computed;
                        expInp.dataset.autoCalculated = '1';
                    }
                }
            });
            expInp.addEventListener('input', function () {
                expInp.dataset.autoCalculated = '0';
            });
        }
        if (focusBtn && lotInp) {
            focusBtn.addEventListener('click', function () {
                lotInp.focus();
                lotInp.select();
            });
        }
        if (dupBtn) {
            dupBtn.addEventListener('click', function () {
                const newRow = addLotRow(false);
                if (!newRow) return;
                const copyMap = [
                    ['.pm-lot-qty', 'value'],
                    ['.pm-lot-mfg', 'value'],
                    ['.pm-lot-exp', 'value'],
                    ['.pm-lot-qc', 'value'],
                    ['.pm-lot-wh', 'value'],
                ];
                copyMap.forEach(function ([sel, prop]) {
                    const src = row.querySelector(sel);
                    const dst = newRow.querySelector(sel);
                    if (src && dst) dst[prop] = src[prop];
                });
                const srcLoc = row.querySelector('.pm-lot-loc');
                syncRowLocations(newRow, srcLoc ? srcLoc.value : '');
                recalcOpeningTotal();
            });
        }
        if (remBtn) {
            remBtn.addEventListener('click', function () {
                row.remove();
                reindexLotRows();
                recalcOpeningTotal();
            });
        }
    }

    let nextLotIdx = openingTbody ? openingTbody.querySelectorAll('.pm-lot-row').length : 0;
    function addLotRow(applyDefaults = true) {
        if (!openingTpl || !openingTbody) return null;
        const html = openingTpl.innerHTML.replace(/__IDX__/g, String(nextLotIdx++));
        const tmp = document.createElement('tbody');
        tmp.innerHTML = html.trim();
        const row = tmp.firstElementChild;
        if (!row) return null;
        openingTbody.appendChild(row);
        bindLotRow(row);
        if (applyDefaults) {
            applyDefaultsToLotRow(row);
        }
        reindexLotRows();
        syncUomSuffixesAndStep();
        return row;
    }

    function syncOpeningStockVisibility() {
        if (isEditMode || !openingToggle || !openingWrap) return;
        const on = openingToggle.checked;
        openingWrap.classList.toggle('d-none', !on);

        openingWrap.querySelectorAll('input, select').forEach(function (el) {
            if (el.classList.contains('pm-lot-loc')) {
                if (!on) {
                    el.disabled = true;
                    el.required = false;
                }
                return;
            }
            el.disabled = !on;
            if (el.classList.contains('pm-lot-qty') || el.classList.contains('pm-lot-wh')) {
                el.required = on;
            }
        });

        if (on && openingTbody) {
            if (openingTbody.querySelectorAll('.pm-lot-row').length === 0) {
                addLotRow(true);
            } else {
                openingTbody.querySelectorAll('.pm-lot-row').forEach(function (row) {
                    syncRowLocations(row);
                });
            }
        }

        syncSwitchText(openingToggle, 'openingStockAvailableText');
        recalcOpeningTotal();
    }

    // Event Bindings
    if (statusSel) {
        statusSel.addEventListener('change', syncStatusDot);
    }
    if (baseUomSel) {
        baseUomSel.addEventListener('change', syncUomSuffixesAndStep);
    }
    if (materialTypeSel && !isEditMode) {
        materialTypeSel.addEventListener('change', function () {
            const mappedWh = matTypeWhMap[materialTypeSel.value] || '';
            if (defaultWhSel && defaultWhSel.dataset.userEdited !== '1') {
                defaultWhSel.value = mappedWh ? String(mappedWh) : '';
                if (openingTbody) {
                    openingTbody.querySelectorAll('.pm-lot-row').forEach(function (row) {
                        const whSel = row.querySelector('.pm-lot-wh');
                        if (whSel && whSel.dataset.userEdited !== '1') {
                            whSel.value = mappedWh ? String(mappedWh) : '';
                            syncRowLocations(row);
                        }
                    });
                }
            }
        });
    }
    if (defaultWhSel) {
        defaultWhSel.addEventListener('change', function (e) {
            if (e.isTrusted) {
                defaultWhSel.dataset.userEdited = '1';
            }
            if (!isEditMode && openingTbody && defaultWhSel.value) {
                openingTbody.querySelectorAll('.pm-lot-row').forEach(function (row) {
                    const whSel = row.querySelector('.pm-lot-wh');
                    if (whSel && whSel.dataset.userEdited !== '1') {
                        whSel.value = defaultWhSel.value;
                        syncRowLocations(row);
                    }
                });
            }
        });
    }
    if (rackSel) {
        rackSel.addEventListener('change', function () {
            syncDefaultStorageLocationHidden();
            if (!isEditMode && openingTbody && defaultLocHidden && defaultLocHidden.value) {
                openingTbody.querySelectorAll('.pm-lot-row').forEach(function (row) {
                    const locSel = row.querySelector('.pm-lot-loc');
                    if (locSel && !locSel.disabled && locSel.dataset.userEdited !== '1') {
                        if (locSel.querySelector(`option[value="${defaultLocHidden.value}"]`)) {
                            locSel.value = defaultLocHidden.value;
                        }
                    }
                });
            }
        });
    }

    if (saleableChk) saleableChk.addEventListener('change', () => syncSwitchText(saleableChk, 'prodSaleableText'));
    if (gstAppChk) gstAppChk.addEventListener('change', syncGstAndCess);
    if (cessAppChk) cessAppChk.addEventListener('change', syncGstAndCess);
    if (batchChk) batchChk.addEventListener('change', () => syncSwitchText(batchChk, 'batchTrackText'));
    if (mfgReqChk) mfgReqChk.addEventListener('change', () => syncSwitchText(mfgReqChk, 'mfgReqText'));
    if (expReqChk) expReqChk.addEventListener('change', () => syncSwitchText(expReqChk, 'expReqText'));
    if (qcChk) {
        qcChk.addEventListener('change', function () {
            syncSwitchText(qcChk, 'qcReqText');
            if (!isEditMode && openingTbody) {
                openingTbody.querySelectorAll('.pm-lot-qc').forEach(function (qcSel) {
                    if (qcSel.dataset.userEdited !== '1') {
                        qcSel.value = qcChk.checked ? 'QC Pending' : 'QC Approved';
                    }
                });
            }
        });
    }

    if (shelfAppChk) {
        shelfAppChk.addEventListener('change', function () {
            syncShelfLifeFields();
            recalcAllAutoExpiryDates();
        });
    }
    if (shelfLifeInp) {
        shelfLifeInp.addEventListener('input', recalcAllAutoExpiryDates);
        shelfLifeInp.addEventListener('change', recalcAllAutoExpiryDates);
    }
    if (shelfUnitSel) {
        shelfUnitSel.addEventListener('change', function () {
            if (shelfUnitHidden) shelfUnitHidden.value = shelfUnitSel.value || 'Months';
            recalcAllAutoExpiryDates();
        });
    }

    if (openingToggle) {
        openingToggle.addEventListener('change', syncOpeningStockVisibility);
    }
    if (addLotBtn) {
        addLotBtn.addEventListener('click', function () {
            addLotRow(true);
        });
    }
    if (openingTbody) {
        openingTbody.querySelectorAll('.pm-lot-row').forEach(function (row) {
            bindLotRow(row);
            syncRowLocations(row);
        });
    }

    // Initial state sync
    syncAllSwitchTexts();
    syncStatusDot();
    syncDefaultStorageLocationHidden();
    syncGstAndCess();
    syncShelfLifeFields();
    syncUomSuffixesAndStep();
    syncOpeningStockVisibility();

    // Auto-suggest Default Warehouse on Create when Material Type is already selected and Default Warehouse is blank
    if (!isEditMode && materialTypeSel && materialTypeSel.value && defaultWhSel && !defaultWhSel.value) {
        const mapped = matTypeWhMap[materialTypeSel.value] || '';
        if (mapped) {
            defaultWhSel.value = String(mapped);
        }
    }
})();
</script>
