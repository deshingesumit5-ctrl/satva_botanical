@php
    $isEdit = isset($material) && $material->exists;
    $isDraft = !$isEdit || $material->isDraft();
    $isFinalized = $isEdit && !$isDraft;
    $hasDeps = $isEdit && ($hasOperationalDeps ?? false);

    $gstPresetRates = ['0', '5', '12', '18', '28'];
    $currentGstApplicable = (bool) old('gst_applicable', $isEdit ? $material->gst_applicable : false);
    $currentGstRate = old('gst_rate', $isEdit && $material->gst_rate !== null ? rtrim(rtrim(number_format((float) $material->gst_rate, 2, '.', ''), '0'), '.') : '');
    $currentCessApplicable = (bool) old('cess_applicable', $isEdit ? $material->cess_applicable : false);
    $currentCessRate = old('cess_rate', $isEdit && $material->cess_rate !== null ? rtrim(rtrim(number_format((float) $material->cess_rate, 2, '.', ''), '0'), '.') : '');

    $currentShelfLifeApplicable = (bool) old('shelf_life_applicable', $isEdit ? $material->shelf_life_applicable : false);
    $currentShelfLifeDays = old('shelf_life_days', $isEdit ? ($material->shelf_life_days ?? $material->shelf_life) : '');

    $initStock = $isEdit ? $material->initialStock : null;
    $currentInitAvailable = (bool) old('initial_stock_available', $isEdit ? $material->initial_stock_available : false);
    $initRows = old('initial_stock_rows');
    if (!is_array($initRows)) {
        $initRows = $initStock ? $initStock->details->map(fn($d) => [
            'lot_number'          => $d->lot_number,
            'external_lot_number' => $d->external_lot_number,
            'lot_creation_date'   => $d->lot_creation_date?->format('Y-m-d'),
            'manufacturing_date'  => $d->manufacturing_date?->format('Y-m-d'),
            'expiry_date'         => $d->expiry_date?->format('Y-m-d'),
            'quantity'            => $d->quantity !== null ? rtrim(rtrim((string) $d->quantity, '0'), '.') : '',
            'warehouse_id'        => $d->warehouse_id,
            'storage_location_id' => $d->storage_location_id,
            'qc_status'           => $d->qc_status,
            'remarks'             => $d->remarks,
        ])->values()->all() : [];
    }
    $selectedUomObj = $uoms->firstWhere('id', (int) old('base_uom_id', $isEdit ? $material->base_uom_id : 0));
    $uomCodeLabel = $selectedUomObj ? $selectedUomObj->uom_code : ($isEdit ? ($material->baseUom->uom_code ?? '-') : '-');
@endphp

<input type="hidden" name="save_action" id="materialSaveActionInput" value="{{ $isFinalized ? 'update' : 'finalize' }}">

@if($isEdit)
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 p-2 rounded border bg-light">
        <div class="d-flex align-items-center gap-2">
            <span class="small text-muted fw-semibold">Material ID:</span>
            <span class="badge bg-light text-dark border">#{{ $material->id }}</span>
            <span class="small text-muted fw-semibold ms-2">Material Status:</span>
            @if($material->isDraft())
                <span class="badge-pill badge-pending"><span class="badge-dot"></span>Draft</span>
            @elseif($material->status === 'Active')
                <span class="badge-status badge-status-active">Finalized</span>
            @else
                <span class="badge-status badge-status-inactive">Inactive</span>
            @endif
        </div>
        @if($isFinalized)
            <span class="small text-muted"><i class="bi bi-lock me-1"></i>Material Code, Fixed UOM, Lot Tracking &amp; Initial Stock are locked after finalization.</span>
        @else
            <span class="small text-success"><i class="bi bi-pencil-square me-1"></i>Draft mode: You can save changes as Draft or Final Save to activate.</span>
        @endif
    </div>
@endif

<!-- Section 1: Basic Information -->
<div class="mb-4">
    <h6 class="fw-bold text-dark border-bottom pb-2 mb-3"><i class="bi bi-info-circle text-success me-1"></i> Basic Information</h6>
    <div class="row g-3">
        <div class="col-md-3 col-12">
            <label class="form-label">
                Material Code
                @if(!$isEdit)
                    <span class="text-success fw-normal text-lowercase" style="font-size: 10.5px;">(blank = auto)</span>
                @endif
            </label>
            <input type="text" name="material_code" class="form-control @error('material_code') is-invalid @enderror"
                value="{{ old('material_code', $isEdit ? $material->material_code : '') }}"
                {{ $isFinalized ? 'readonly' : '' }}
                placeholder="e.g. RM-GARC-001">
            @error('material_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-3 col-12">
            <label class="form-label required">Material Name</label>
            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                value="{{ old('name', $isEdit ? $material->name : '') }}" required placeholder="e.g. Acetone / Raw Rind">
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-3 col-12">
            <label class="form-label required">Material Category</label>
            <select name="category_id" id="materialCategorySelect" class="form-select @error('category_id') is-invalid @enderror" required>
                <option value="">Select Category</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" {{ (string) old('category_id', $isEdit ? $material->category_id : '') === (string) $cat->id ? 'selected' : '' }}>
                        {{ $cat->full_path }} ({{ $cat->code }})@if($cat->status !== 'Active') [Inactive]@endif
                    </option>
                @endforeach
            </select>
            @error('category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-3 col-12">
            <label class="form-label required">Fixed UOM</label>
            <select name="base_uom_id" id="materialBaseUomSelect" class="form-select uom-select @error('base_uom_id') is-invalid @enderror"
                {{ $isFinalized ? 'disabled' : '' }} required>
                <option value="">Select UOM</option>
                @foreach($uoms as $u)
                    <option value="{{ $u->id }}" data-uom-code="{{ $u->uom_code }}" data-uom-precision="{{ $u->decimal_precision ?? 2 }}"
                        {{ (string) old('base_uom_id', $isEdit ? $material->base_uom_id : '') === (string) $u->id ? 'selected' : '' }}>
                        {{ $u->display_label }}@if($u->status !== 'Active') (Inactive)@endif
                    </option>
                @endforeach
            </select>
            @if($isFinalized)
                <input type="hidden" name="base_uom_id" value="{{ $material->base_uom_id }}">
            @endif
            @error('base_uom_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-3 col-12">
            <label class="form-label required">Physical State</label>
            <select name="material_type" class="form-select @error('material_type') is-invalid @enderror" required>
                @foreach(['Solid', 'Liquid', 'Powder', 'Gas'] as $pt)
                    <option value="{{ $pt }}" {{ old('material_type', $isEdit ? $material->material_type : 'Solid') === $pt ? 'selected' : '' }}>{{ $pt }}</option>
                @endforeach
            </select>
            @error('material_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-3 col-12">
            <label class="form-label">Grade</label>
            <input type="text" name="grade" class="form-control @error('grade') is-invalid @enderror"
                value="{{ old('grade', $isEdit ? $material->grade : '') }}" placeholder="e.g. IP / AR / LR">
            @error('grade')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-3 col-12">
            <label class="form-label">Description</label>
            <textarea name="description" class="form-control @error('description') is-invalid @enderror" rows="2"
                placeholder="General material description">{{ old('description', $isEdit ? $material->description : '') }}</textarea>
            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-3 col-12">
            <label class="form-label">Specification</label>
            <textarea name="specification" class="form-control @error('specification') is-invalid @enderror" rows="2"
                placeholder="Technical or physical specifications">{{ old('specification', $isEdit ? $material->specification : '') }}</textarea>
            @error('specification')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>
</div>

<!-- Section 2: Usage, Tracking & Inventory Configuration -->
<div class="mb-4">
    <h6 class="fw-bold text-dark border-bottom pb-2 mb-3"><i class="bi bi-sliders text-success me-1"></i> Usage, Lot &amp; Quality Configuration</h6>
    <div class="p-3 bg-light rounded border">
        <div class="row g-3">
            @php
                $usageCheckboxes = [
                    ['name' => 'purchase_applicable', 'label' => 'Purchase Applicable', 'default' => true, 'locked' => false],
                    ['name' => 'production_consumption_applicable', 'label' => 'Production Consumption Applicable', 'default' => true, 'locked' => false],
                    ['name' => 'production_output_applicable', 'label' => 'Production Output Applicable', 'default' => false, 'locked' => false],
                    ['name' => 'inventory_applicable', 'label' => 'Inventory Applicable', 'default' => true, 'locked' => $hasDeps],
                    ['name' => 'sales_applicable', 'label' => 'Sales Applicable', 'default' => false, 'locked' => false],
                    ['name' => 'reusable_recoverable', 'label' => 'Reusable / Recoverable', 'default' => false, 'locked' => false],
                    ['name' => 'qc_required', 'label' => 'QC Applicable', 'default' => false, 'locked' => $hasDeps],
                    ['name' => 'lot_tracking', 'label' => 'Lot Tracking Mandatory', 'default' => true, 'locked' => $isFinalized],
                    ['name' => 'is_hazardous', 'label' => 'Hazardous / Flammable', 'default' => false, 'locked' => false],
                ];
            @endphp
            @foreach($usageCheckboxes as $chk)
                @php
                    $isChecked = (bool) old($chk['name'], $isEdit ? $material->{$chk['name']} : $chk['default']);
                @endphp
                <div class="col-md-4 col-sm-6 col-12">
                    @if($chk['locked'])
                        <input type="hidden" name="{{ $chk['name'] }}" value="{{ $isChecked ? '1' : '0' }}">
                    @else
                        <input type="hidden" name="{{ $chk['name'] }}" value="0">
                    @endif
                    <div class="form-check form-switch">
                        <input class="form-check-input material-usage-chk" type="checkbox"
                            name="{{ $chk['name'] }}" value="1" id="mat_{{ $chk['name'] }}"
                            {{ $isChecked ? 'checked' : '' }} {{ $chk['locked'] ? 'disabled' : '' }}>
                        <label class="form-check-label small fw-medium" for="mat_{{ $chk['name'] }}">
                            {{ $chk['label'] }}
                            @if($chk['name'] === 'qc_required')<span class="text-muted small" id="materialQcHint"></span>@endif
                        </label>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>

<!-- Section 3: GST & HSN Configuration -->
<div class="mb-4">
    <h6 class="fw-bold text-dark border-bottom pb-2 mb-3"><i class="bi bi-receipt text-success me-1"></i> HSN &amp; GST Configuration</h6>
    <div class="row g-3">
        <div class="col-md-2 col-12">
            <label class="form-label">HSN Code</label>
            <input type="text" name="hsn_code" class="form-control @error('hsn_code') is-invalid @enderror"
                value="{{ old('hsn_code', $isEdit ? $material->hsn_code : '') }}" placeholder="e.g. 29141100">
            @error('hsn_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-2 col-12">
            <label class="form-label required">GST Applicable</label>
            <select name="gst_applicable" id="matGstApplicable" class="form-select @error('gst_applicable') is-invalid @enderror" required>
                <option value="0" {{ !$currentGstApplicable ? 'selected' : '' }}>No</option>
                <option value="1" {{ $currentGstApplicable ? 'selected' : '' }}>Yes</option>
            </select>
            @error('gst_applicable')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-2 col-12" id="matGstRateWrap" style="{{ $currentGstApplicable ? '' : 'display:none;' }}">
            <label class="form-label required">GST Rate (%)</label>
            @php
                $gstOptions = ['0', '5', '10', '12', '18', '28'];
                $normalizedGstRate = ($currentGstRate !== '' && $currentGstRate !== null)
                    ? rtrim(rtrim(number_format((float) $currentGstRate, 2, '.', ''), '0'), '.')
                    : '';
                if ($normalizedGstRate !== '' && !in_array($normalizedGstRate, $gstOptions, true)) {
                    $gstOptions[] = $normalizedGstRate;
                    usort($gstOptions, fn($a, $b) => (float) $a <=> (float) $b);
                }
            @endphp
            <select name="gst_rate" id="matGstRateInput" class="form-select @error('gst_rate') is-invalid @enderror">
                <option value="">Select GST %</option>
                @foreach($gstOptions as $rateOpt)
                    <option value="{{ $rateOpt }}" {{ $normalizedGstRate === $rateOpt ? 'selected' : '' }}>{{ $rateOpt }}%</option>
                @endforeach
            </select>
            @error('gst_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-2 col-12" id="matCessApplicableWrap" style="{{ $currentGstApplicable ? '' : 'display:none;' }}">
            <label class="form-label">Cess Applicable</label>
            <select name="cess_applicable" id="matCessApplicable" class="form-select">
                <option value="0" {{ !$currentCessApplicable ? 'selected' : '' }}>No</option>
                <option value="1" {{ $currentCessApplicable ? 'selected' : '' }}>Yes</option>
            </select>
        </div>

        <div class="col-md-2 col-12" id="matCessRateWrap" style="{{ ($currentGstApplicable && $currentCessApplicable) ? '' : 'display:none;' }}">
            <label class="form-label required">Cess Rate (%)</label>
            <input type="number" step="0.01" min="0" max="100" name="cess_rate" id="matCessRateInput"
                class="form-control @error('cess_rate') is-invalid @enderror"
                value="{{ $currentCessRate }}" placeholder="e.g. 1">
            @error('cess_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-2 col-12" id="matGstEffFromWrap" style="{{ $currentGstApplicable ? '' : 'display:none;' }}">
            <label class="form-label">GST Effective From</label>
            <input type="date" name="gst_effective_from" class="form-control @error('gst_effective_from') is-invalid @enderror"
                value="{{ old('gst_effective_from', $isEdit && $material->gst_effective_from ? $material->gst_effective_from->format('Y-m-d') : '') }}">
            @error('gst_effective_from')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>
</div>

<!-- Section 4: Shelf Life, Stock Thresholds & Storage -->
<div class="mb-4">
    <h6 class="fw-bold text-dark border-bottom pb-2 mb-3"><i class="bi bi-shield-check text-success me-1"></i> Shelf Life, Stock Levels &amp; Storage</h6>
    <div class="row g-3">
        <div class="col-md-2 col-12">
            <label class="form-label">Shelf Life Applicable</label>
            <select name="shelf_life_applicable" id="matShelfLifeApplicable" class="form-select">
                <option value="0" {{ !$currentShelfLifeApplicable ? 'selected' : '' }}>No</option>
                <option value="1" {{ $currentShelfLifeApplicable ? 'selected' : '' }}>Yes</option>
            </select>
        </div>

        <div class="col-md-2 col-12" id="matShelfLifeDaysWrap" style="{{ $currentShelfLifeApplicable ? '' : 'display:none;' }}">
            <label class="form-label required">Shelf Life (Days)</label>
            <input type="number" min="1" step="1" name="shelf_life_days" id="matShelfLifeDaysInput"
                class="form-control @error('shelf_life_days') is-invalid @enderror"
                value="{{ $currentShelfLifeDays }}" placeholder="e.g. 365">
            @error('shelf_life_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-2 col-12">
            <label class="form-label">Min Stock Level</label>
            <input type="number" step="0.0001" min="0" name="min_stock" class="form-control @error('min_stock') is-invalid @enderror"
                value="{{ old('min_stock', $isEdit ? ($material->min_stock ?? 0) : '0') }}">
            @error('min_stock')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-2 col-12">
            <label class="form-label">Reorder Level</label>
            <input type="number" step="0.0001" min="0" name="reorder_level" class="form-control @error('reorder_level') is-invalid @enderror"
                value="{{ old('reorder_level', $isEdit ? ($material->reorder_level ?? 0) : '0') }}">
            @error('reorder_level')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-2 col-12">
            <label class="form-label">Max Stock Level</label>
            <input type="number" step="0.0001" min="0" name="max_stock_level" class="form-control @error('max_stock_level') is-invalid @enderror"
                value="{{ old('max_stock_level', $isEdit ? $material->max_stock_level : '') }}" placeholder="Optional">
            @error('max_stock_level')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        @if($isFinalized)
            <div class="col-md-2 col-12">
                <label class="form-label required">Status</label>
                <select name="status" class="form-select" data-keep-select="1" required>
                    <option value="Active" {{ old('status', $material->status) === 'Active' ? 'selected' : '' }}>Active (Finalized)</option>
                    <option value="Inactive" {{ old('status', $material->status) === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                </select>
            </div>
        @endif

        <div class="col-12">
            @php
                $selectedEligibleWhIds = (array) old(
                    'warehouse_ids',
                    $isEdit ? $material->warehouses->pluck('id')->all() : []
                );
            @endphp
            <label class="form-label">
                Eligible / Allowed Warehouses
                <span class="text-muted fw-normal text-lowercase" style="font-size: 11px;">(leave blank = all active warehouses allowed)</span>
            </label>
            <x-multi-warehouse-picker
                name="warehouse_ids"
                id="materialEligibleWarehousesPicker"
                :warehouses="$warehouses"
                :selected="$selectedEligibleWhIds"
                placeholder="All Active Warehouses Allowed"
                :track-presence="true"
            />
            @error('warehouse_ids')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            @error('warehouse_ids.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-6 col-12">
            <label class="form-label">Storage Instructions</label>
            <textarea name="storage_condition" class="form-control" rows="2"
                placeholder="Store in cool, dry, well-ventilated area...">{{ old('storage_condition', $isEdit ? $material->storage_condition : '') }}</textarea>
        </div>

        <div class="col-md-6 col-12">
            <label class="form-label">Remarks</label>
            <textarea name="remarks" class="form-control" rows="2"
                placeholder="Additional remarks">{{ old('remarks', $isEdit ? $material->remarks : '') }}</textarea>
        </div>
    </div>
</div>

<!-- Section 5: Initial Stock & Lot/Location Allocation -->
@if($isDraft)
    <div class="mb-2" id="initialStockMasterSection">
        <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">
            <i class="bi bi-boxes text-success me-1"></i> Initial Stock Configuration
            <span class="small fw-normal text-muted ms-1">(Posted to Inventory only upon Final Save)</span>
        </h6>

        @php
            $defaultInitQty = old('initial_stock_quantity', $initStock?->total_initial_quantity ?? '');
            if (($defaultInitQty === '' || $defaultInitQty === null) && !empty($initRows)) {
                $sumQty = collect($initRows)->sum(fn($r) => (float) ($r['quantity'] ?? 0));
                $defaultInitQty = $sumQty > 0 ? $sumQty : '';
            }
            $formattedInitQty = ($defaultInitQty !== '' && $defaultInitQty !== null)
                ? rtrim(rtrim(number_format((float) $defaultInitQty, 4, '.', ''), '0'), '.')
                : '';
        @endphp
        <div class="row g-3 mb-3">
            <div class="col-md-3 col-12">
                <label class="form-label required">Is Initial Stock Available?</label>
                <select name="initial_stock_available" id="matInitStockAvailable" class="form-select">
                    <option value="0" {{ !$currentInitAvailable ? 'selected' : '' }}>No</option>
                    <option value="1" {{ $currentInitAvailable ? 'selected' : '' }}>Yes</option>
                </select>
                @error('initial_stock_available')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>

            <div class="col-md-3 col-12 init-stock-meta-field" style="{{ $currentInitAvailable ? '' : 'display:none;' }}">
                <label class="form-label required">Available Stock Quantity (<span class="init-uom-hdr">{{ $uomCodeLabel }}</span>)</label>
                <input type="number" step="0.0001" min="0.0001" name="initial_stock_quantity" id="matInitStockQtyInput"
                    data-uom-qty class="form-control @error('initial_stock_quantity') is-invalid @enderror"
                    value="{{ $formattedInitQty }}" placeholder="Enter available quantity">
                @error('initial_stock_quantity')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="col-md-3 col-12 init-stock-meta-field" style="{{ $currentInitAvailable ? '' : 'display:none;' }}">
                <label class="form-label required">Initial Stock Date</label>
                <input type="date" name="initial_stock_date" id="matInitStockDate"
                    class="form-control @error('initial_stock_date') is-invalid @enderror"
                    value="{{ old('initial_stock_date', $initStock?->initial_stock_date?->format('Y-m-d') ?? now()->toDateString()) }}">
                @error('initial_stock_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="col-md-3 col-12 init-stock-meta-field" style="{{ $currentInitAvailable ? '' : 'display:none;' }}">
                <label class="form-label">Initial Stock Remarks</label>
                <input type="text" name="initial_stock_remarks" class="form-control"
                    value="{{ old('initial_stock_remarks', $initStock?->remarks ?? '') }}"
                    placeholder="Opening balance reference / notes">
            </div>
        </div>

        <div id="initStockAllocationGridWrap" style="{{ $currentInitAvailable ? '' : 'display:none;' }}">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small fw-semibold text-muted">Initial Lot &amp; Storage Location Allocation</span>
                <div class="d-flex align-items-center gap-3">
                    <span class="small fw-bold text-success">Total Initial Stock: <span id="initStockTotalDisplay">0</span> <span id="initStockUomDisplay">{{ $uomCodeLabel }}</span></span>
                    <button type="button" class="btn btn-sm btn-outline-success" id="addInitStockRowBtn">
                        <i class="bi bi-plus-lg me-1"></i> Add Row
                    </button>
                </div>
            </div>

            @error('initial_stock_rows')<div class="alert alert-danger py-2 small mb-2">{{ $message }}</div>@enderror

            <div class="table-responsive border rounded">
                <table class="table table-sm align-middle mb-0" id="initStockTable">
                    <thead class="table-light">
                        <tr>
                            <th style="min-width: 120px;">Lot Number</th>
                            <th style="min-width: 110px;">Ext. Lot No</th>
                            <th style="min-width: 125px;">Mfg Date</th>
                            <th style="min-width: 125px;">Expiry Date</th>
                            <th style="min-width: 110px;">Qty (<span class="init-uom-hdr">{{ $uomCodeLabel }}</span>) <span class="text-danger">*</span></th>
                            <th style="min-width: 160px;">Warehouse <span class="text-danger">*</span></th>
                            <th style="min-width: 170px;">Storage Location</th>
                            <th style="min-width: 130px;">QC Status</th>
                            <th style="width: 45px;" class="text-end"></th>
                        </tr>
                    </thead>
                    <tbody id="initStockTbody">
                        @foreach($initRows as $rIdx => $r)
                            @php
                                $rWhId = (int) ($r['warehouse_id'] ?? 0);
                                $whInfo = $rWhId && isset($warehouseLocationsMap[$rWhId]) ? $warehouseLocationsMap[$rWhId] : null;
                                $whDetailed = $whInfo ? (bool) $whInfo['detailed_location_tracking'] : false;
                                $whLocs = $whInfo ? $whInfo['locations'] : [];
                            @endphp
                            <tr class="init-stock-row" data-row-idx="{{ $rIdx }}">
                                <td><input type="text" name="initial_stock_rows[{{ $rIdx }}][lot_number]" class="form-control form-control-sm" value="{{ $r['lot_number'] ?? '' }}" placeholder="LOT-001"></td>
                                <td><input type="text" name="initial_stock_rows[{{ $rIdx }}][external_lot_number]" class="form-control form-control-sm" value="{{ $r['external_lot_number'] ?? '' }}" placeholder="Supplier lot"></td>
                                <td><input type="date" name="initial_stock_rows[{{ $rIdx }}][manufacturing_date]" class="form-control form-control-sm init-mfg-date" value="{{ $r['manufacturing_date'] ?? '' }}"></td>
                                <td><input type="date" name="initial_stock_rows[{{ $rIdx }}][expiry_date]" class="form-control form-control-sm init-exp-date" value="{{ $r['expiry_date'] ?? '' }}"></td>
                                <td><input type="number" step="0.0001" min="0.0001" name="initial_stock_rows[{{ $rIdx }}][quantity]" data-uom-qty class="form-control form-control-sm init-qty-input" value="{{ $r['quantity'] ?? '' }}" placeholder="0"></td>
                                <td>
                                    <select name="initial_stock_rows[{{ $rIdx }}][warehouse_id]" class="form-select form-select-sm init-wh-select">
                                        <option value="">Select Warehouse</option>
                                        @foreach($warehouses as $wh)
                                            <option value="{{ $wh->id }}" data-is-default="{{ $wh->is_default ? '1' : '0' }}" {{ (string) ($r['warehouse_id'] ?? '') === (string) $wh->id ? 'selected' : '' }}>{{ $wh->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <select name="initial_stock_rows[{{ $rIdx }}][storage_location_id]" class="form-select form-select-sm init-loc-select {{ $whDetailed ? '' : 'd-none' }}">
                                        <option value="">Select Location</option>
                                        @foreach($whLocs as $locOpt)
                                            <option value="{{ $locOpt['id'] }}" {{ (string) ($r['storage_location_id'] ?? '') === (string) $locOpt['id'] ? 'selected' : '' }}>{{ $locOpt['label'] }}</option>
                                        @endforeach
                                    </select>
                                    <span class="text-muted small init-loc-na {{ $whDetailed ? 'd-none' : '' }}">Warehouse-level</span>
                                </td>
                                <td>
                                    <select name="initial_stock_rows[{{ $rIdx }}][qc_status]" class="form-select form-select-sm init-qc-select">
                                        <option value="">Select QC</option>
                                        @foreach(\App\Models\Material::QC_STATUSES as $qcs)
                                            <option value="{{ $qcs }}" {{ ($r['qc_status'] ?? '') === $qcs ? 'selected' : '' }}>{{ $qcs }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-icon btn-outline-danger remove-init-row-btn" title="Remove"><i class="bi bi-trash"></i></button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <template id="initStockRowTemplate">
        <tr class="init-stock-row" data-row-idx="__IDX__">
            <td><input type="text" name="initial_stock_rows[__IDX__][lot_number]" class="form-control form-control-sm" placeholder="LOT-001"></td>
            <td><input type="text" name="initial_stock_rows[__IDX__][external_lot_number]" class="form-control form-control-sm" placeholder="Supplier lot"></td>
            <td><input type="date" name="initial_stock_rows[__IDX__][manufacturing_date]" class="form-control form-control-sm init-mfg-date"></td>
            <td><input type="date" name="initial_stock_rows[__IDX__][expiry_date]" class="form-control form-control-sm init-exp-date"></td>
            <td><input type="number" step="0.0001" min="0.0001" name="initial_stock_rows[__IDX__][quantity]" data-uom-qty class="form-control form-control-sm init-qty-input" placeholder="0"></td>
            <td>
                <select name="initial_stock_rows[__IDX__][warehouse_id]" class="form-select form-select-sm init-wh-select">
                    <option value="">Select Warehouse</option>
                    @foreach($warehouses as $wh)
                        <option value="{{ $wh->id }}" data-is-default="{{ $wh->is_default ? '1' : '0' }}">{{ $wh->name }}</option>
                    @endforeach
                </select>
            </td>
            <td>
                <select name="initial_stock_rows[__IDX__][storage_location_id]" class="form-select form-select-sm init-loc-select d-none">
                    <option value="">Select Location</option>
                </select>
                <span class="text-muted small init-loc-na">Warehouse-level</span>
            </td>
            <td>
                <select name="initial_stock_rows[__IDX__][qc_status]" class="form-select form-select-sm init-qc-select">
                    <option value="">Select QC</option>
                    @foreach(\App\Models\Material::QC_STATUSES as $qcs)
                        <option value="{{ $qcs }}">{{ $qcs }}</option>
                    @endforeach
                </select>
            </td>
            <td class="text-end">
                <button type="button" class="btn btn-sm btn-icon btn-outline-danger remove-init-row-btn" title="Remove"><i class="bi bi-trash"></i></button>
            </td>
        </tr>
    </template>
@else
    <div class="p-3 bg-light rounded border">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <div class="small fw-bold text-dark"><i class="bi bi-lock-fill text-success me-1"></i> Initial Stock (Locked after Finalization)</div>
                <div class="small text-muted">
                    @if($material->initial_stock_posted && $initStock)
                        Posted {{ rtrim(rtrim((string) $initStock->total_initial_quantity, '0'), '.') }} {{ $uomCodeLabel }}
                        on {{ $initStock->initial_stock_date?->format('d-m-Y') ?? '-' }}
                        (Ref: {{ $initStock->inventory_transaction_reference ?? 'OPENING_STOCK' }}).
                    @else
                        Finalized without Initial Stock. Use Purchase GRN, Production Output, or Stock Adjustment for stock updates.
                    @endif
                </div>
            </div>
        </div>
    </div>
@endif

<script>
(function () {
    const categoryMeta = @json($categoryMeta ?? []);
    const whMap = @json($warehouseLocationsMap ?? []);
    const isEditMode = @json($isEdit);
    const isDraftMode = @json($isDraft);

    const catSel = document.getElementById('materialCategorySelect');
    const uomSel = document.getElementById('materialBaseUomSelect');
    const qcChk = document.getElementById('mat_qc_required');
    const qcHint = document.getElementById('materialQcHint');
    const invChk = document.getElementById('mat_inventory_applicable');

    const gstSel = document.getElementById('matGstApplicable');
    const gstRateWrap = document.getElementById('matGstRateWrap');
    const gstRateInp = document.getElementById('matGstRateInput');
    const cessAppWrap = document.getElementById('matCessApplicableWrap');
    const cessSel = document.getElementById('matCessApplicable');
    const cessRateWrap = document.getElementById('matCessRateWrap');
    const cessRateInp = document.getElementById('matCessRateInput');
    const gstEffWrap = document.getElementById('matGstEffFromWrap');

    const shelfSel = document.getElementById('matShelfLifeApplicable');
    const shelfDaysWrap = document.getElementById('matShelfLifeDaysWrap');
    const shelfDaysInp = document.getElementById('matShelfLifeDaysInput');

    const initAvailSel = document.getElementById('matInitStockAvailable');
    const initQtyInp = document.getElementById('matInitStockQtyInput');
    const initSection = document.getElementById('initialStockMasterSection');
    const initGridWrap = document.getElementById('initStockAllocationGridWrap');
    const initTbody = document.getElementById('initStockTbody');
    const initTemplate = document.getElementById('initStockRowTemplate');
    const addInitBtn = document.getElementById('addInitStockRowBtn');
    const initTotalEl = document.getElementById('initStockTotalDisplay');
    const initUomEl = document.getElementById('initStockUomDisplay');

    function syncGstUI() {
        if (!gstSel) return;
        const on = gstSel.value === '1';
        [gstRateWrap, cessAppWrap, gstEffWrap].forEach(el => { if (el) el.style.display = on ? '' : 'none'; });
        if (gstRateInp) gstRateInp.required = on;
        const cessOn = on && cessSel && cessSel.value === '1';
        if (cessRateWrap) cessRateWrap.style.display = cessOn ? '' : 'none';
        if (cessRateInp) cessRateInp.required = cessOn;
    }

    function syncShelfUI() {
        if (!shelfSel) return;
        const on = shelfSel.value === '1';
        if (shelfDaysWrap) shelfDaysWrap.style.display = on ? '' : 'none';
        if (shelfDaysInp) shelfDaysInp.required = on;
    }

    function syncUomLabel() {
        if (!uomSel) return;
        const opt = uomSel.options[uomSel.selectedIndex];
        const code = opt ? (opt.dataset.uomCode || '-') : '-';
        if (initUomEl) initUomEl.textContent = code;
        document.querySelectorAll('.init-uom-hdr').forEach(el => el.textContent = code);
        if (typeof window.syncUomStepFromSelect === 'function') {
            window.syncUomStepFromSelect(uomSel);
        }
        const prec = opt ? opt.dataset.uomPrecision : undefined;
        if (prec !== undefined && prec !== '') {
            const p = Math.max(0, Math.min(4, parseInt(prec, 10) || 2));
            const step = p === 0 ? '1' : '0.' + '0'.repeat(p - 1) + '1';
            document.querySelectorAll('.init-qty-input').forEach(inp => inp.setAttribute('step', step));
        }
    }

    function applyCategoryDefaults(prepopulateFlags) {
        if (!catSel) return;
        const info = categoryMeta[catSel.value];
        if (!info) return;

        if (prepopulateFlags) {
            [
                'purchase_applicable',
                'production_consumption_applicable',
                'production_output_applicable',
                'inventory_applicable',
                'sales_applicable',
            ].forEach(flag => {
                const cb = document.getElementById('mat_' + flag);
                if (cb && !cb.disabled) {
                    cb.checked = !!info[flag];
                }
            });
            if (qcChk && !qcChk.disabled) {
                qcChk.checked = !!info.qc_applicable;
            }
            if (info.default_uom_id && uomSel && !uomSel.disabled && (!uomSel.value || uomSel.dataset.autoSuggested === '1')) {
                if (uomSel.querySelector(`option[value="${info.default_uom_id}"]`)) {
                    uomSel.value = String(info.default_uom_id);
                    uomSel.dataset.autoSuggested = '1';
                    syncUomLabel();
                }
            }
        }

        if (qcChk) {
            if (!info.qc_applicable) {
                qcChk.checked = false;
                qcChk.disabled = true;
                if (qcHint) qcHint.textContent = '(Disabled by Category)';
            } else if (!@json($hasDeps)) {
                qcChk.disabled = false;
                if (qcHint) qcHint.textContent = '';
            }
        }
        syncInitStockVisibility();
    }

    function syncInitStockVisibility() {
        if (!isDraftMode || !initSection || !initAvailSel) return;
        const invOn = invChk ? invChk.checked : true;
        if (!invOn) {
            initAvailSel.value = '0';
            initAvailSel.disabled = true;
        } else {
            initAvailSel.disabled = false;
        }
        const availOn = invOn && initAvailSel.value === '1';
        document.querySelectorAll('.init-stock-meta-field').forEach(el => {
            el.style.display = availOn ? '' : 'none';
        });
        if (initQtyInp) {
            initQtyInp.required = availOn;
        }
        if (initGridWrap) {
            initGridWrap.style.display = availOn ? '' : 'none';
        }
        if (availOn && initTbody && initTbody.querySelectorAll('.init-stock-row').length === 0) {
            addInitRow();
        }
    }

    function recalcInitTotal() {
        if (!initTotalEl || !initTbody) return;
        let sum = 0;
        initTbody.querySelectorAll('.init-qty-input').forEach(inp => {
            const v = parseFloat(inp.value || '0');
            if (!isNaN(v) && v > 0) sum += v;
        });
        const formatted = Number(sum.toFixed(4)).toString();
        initTotalEl.textContent = formatted;
        if (initQtyInp && document.activeElement !== initQtyInp && sum > 0) {
            initQtyInp.value = formatted;
        }
    }

    function applyDefaultsToRow(row) {
        if (!row) return;
        const whSel = row.querySelector('.init-wh-select');
        const qcSel = row.querySelector('.init-qc-select');
        if (whSel && !whSel.value) {
            const defOpt = whSel.querySelector('option[data-is-default="1"]')
                || Array.from(whSel.options).find(o => o.value !== '');
            if (defOpt) {
                whSel.value = defOpt.value;
                whSel.dispatchEvent(new Event('change'));
            }
        }
        if (qcSel && !qcSel.value) {
            qcSel.value = (qcChk && qcChk.checked) ? 'QC Pending' : 'Released';
        }
    }

    function syncTopQtyToFirstRow() {
        if (!initQtyInp || !initTbody) return;
        const rows = initTbody.querySelectorAll('.init-stock-row');
        if (rows.length === 0) {
            addInitRow();
        }
        const firstRow = initTbody.querySelector('.init-stock-row');
        if (!firstRow) return;
        const rowQty = firstRow.querySelector('.init-qty-input');
        if (rowQty && initTbody.querySelectorAll('.init-stock-row').length === 1) {
            rowQty.value = initQtyInp.value;
        }
        applyDefaultsToRow(firstRow);
        recalcInitTotal();
    }

    function bindInitRow(row) {
        const whSel = row.querySelector('.init-wh-select');
        const locSel = row.querySelector('.init-loc-select');
        const locNa = row.querySelector('.init-loc-na');
        const qtyInp = row.querySelector('.init-qty-input');
        const mfgInp = row.querySelector('.init-mfg-date');
        const expInp = row.querySelector('.init-exp-date');
        const remBtn = row.querySelector('.remove-init-row-btn');

        function syncWhLocations() {
            if (!whSel || !locSel) return;
            const whId = whSel.value;
            const info = whMap[whId];
            const prevLoc = locSel.value;
            if (info && info.detailed_location_tracking) {
                locSel.classList.remove('d-none');
                if (locNa) locNa.classList.add('d-none');
                locSel.innerHTML = '<option value="">Select Location</option>' +
                    (info.locations || []).map(l => `<option value="${l.id}">${l.label}</option>`).join('');
                if (prevLoc && locSel.querySelector(`option[value="${prevLoc}"]`)) {
                    locSel.value = prevLoc;
                } else if (!prevLoc && locSel.options.length > 1) {
                    locSel.selectedIndex = 1;
                }
            } else {
                locSel.classList.add('d-none');
                locSel.value = '';
                if (locNa) locNa.classList.remove('d-none');
            }
        }

        if (whSel) {
            whSel.addEventListener('change', syncWhLocations);
        }
        if (qtyInp) {
            qtyInp.addEventListener('input', recalcInitTotal);
        }
        if (mfgInp && expInp) {
            mfgInp.addEventListener('change', function () {
                const days = parseInt(shelfDaysInp?.value || '0', 10);
                if (mfgInp.value && days > 0 && shelfSel?.value === '1') {
                    const d = new Date(mfgInp.value + 'T00:00:00');
                    d.setDate(d.getDate() + days);
                    expInp.value = d.toISOString().slice(0, 10);
                }
            });
        }
        if (remBtn) {
            remBtn.addEventListener('click', function () {
                row.remove();
                recalcInitTotal();
            });
        }
    }

    let nextRowIdx = initTbody ? initTbody.querySelectorAll('.init-stock-row').length : 0;
    function addInitRow() {
        if (!initTemplate || !initTbody) return;
        const html = initTemplate.innerHTML.replace(/__IDX__/g, String(nextRowIdx++));
        const tmp = document.createElement('tbody');
        tmp.innerHTML = html.trim();
        const row = tmp.firstElementChild;
        initTbody.appendChild(row);
        bindInitRow(row);
        applyDefaultsToRow(row);
        syncUomLabel();
    }

    if (gstSel) gstSel.addEventListener('change', syncGstUI);
    if (cessSel) cessSel.addEventListener('change', syncGstUI);
    if (shelfSel) shelfSel.addEventListener('change', syncShelfUI);
    if (uomSel) uomSel.addEventListener('change', function () {
        uomSel.dataset.autoSuggested = '0';
        syncUomLabel();
    });
    if (catSel) catSel.addEventListener('change', function () { applyCategoryDefaults(true); });
    if (invChk) invChk.addEventListener('change', syncInitStockVisibility);
    if (initAvailSel) initAvailSel.addEventListener('change', syncInitStockVisibility);
    if (initQtyInp) initQtyInp.addEventListener('input', syncTopQtyToFirstRow);
    if (addInitBtn) addInitBtn.addEventListener('click', addInitRow);
    if (initTbody) initTbody.querySelectorAll('.init-stock-row').forEach(bindInitRow);

    syncGstUI();
    syncShelfUI();
    syncUomLabel();
    if (!isEditMode && catSel && catSel.value) {
        applyCategoryDefaults(true);
    } else {
        applyCategoryDefaults(false);
    }
    syncInitStockVisibility();
    recalcInitTotal();
})();
</script>
