@php
    $isEdit = isset($warehouse) && $warehouse->exists;
    $hasTx = $isEdit ? $warehouse->hasInventoryTransactions() : false;
    $disableBlockers = ($isEdit && $warehouse->detailed_location_tracking)
        ? $warehouse->detailedTrackingDisableBlockers()
        : [];
    $trackingLocked = !empty($disableBlockers);
    $selectedTypeId = old('warehouse_type_id', $warehouse->warehouse_type_id ?? null);
    $selectedCountry = old('country', $warehouse->country ?? 'India');
    $selectedStateId = old('state_id', $warehouse->state_id ?? null);
    $selectedTracking = (string) old('detailed_location_tracking', ($warehouse->detailed_location_tracking ?? false) ? '1' : '0');
    $selectedDefault = (string) old('is_default', ($warehouse->is_default ?? false) ? '1' : '0');
    $selectedStatus = old('status', $warehouse->status ?? 'Active');
    $origTracking = $isEdit ? ($warehouse->detailed_location_tracking ? '1' : '0') : '0';
    $origDefault = $isEdit ? ($warehouse->is_default ? '1' : '0') : '0';
    $origStatus = $isEdit ? ($warehouse->status ?? 'Active') : 'Active';
    $showReasonOnLoad = $isEdit && (
        $errors->has('code_change_reason')
        || $errors->has('change_reason')
        || old('code_change_reason')
        || old('change_reason')
        || ($errors->any() && (
            old('code', $warehouse->code) !== $warehouse->code
            || (string) old('detailed_location_tracking', $origTracking) !== $origTracking
            || (string) old('is_default', $origDefault) !== $origDefault
            || old('status', $origStatus) !== $origStatus
        ))
    );
@endphp

@if($errors->any())
    <div class="alert alert-danger mb-3">
        <ul class="mb-0 small">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-3"
    @if($isEdit)
        data-wh-edit-watch="1"
        data-orig-code="{{ $warehouse->code }}"
        data-orig-tracking="{{ $origTracking }}"
        data-orig-default="{{ $origDefault }}"
        data-orig-status="{{ $origStatus }}"
    @endif>
    <div class="col-md-2">
        <label class="form-label">Warehouse ID</label>
        <input type="text" class="form-control bg-light fw-semibold"
            value="{{ $isEdit ? '#' . $warehouse->id : 'Auto-generated' }}" readonly>
    </div>
    <div class="col-md-3">
        <label class="form-label required">Warehouse Code</label>
        <input type="text" name="code" id="whCodeInput" class="form-control"
            value="{{ old('code', $warehouse->code ?? ($suggestedCode ?? '')) }}"
            data-next-code-url="{{ route('masters.warehouses.next-code') }}"
            data-auto-code="{{ $isEdit ? '0' : '1' }}"
            data-suggested-code="{{ !$isEdit ? ($suggestedCode ?? '') : '' }}"
            placeholder="e.g. WH-RM-001" {{ $hasTx ? 'readonly' : '' }} required>
        @if($hasTx)
            <div class="form-text text-muted small">Locked because inventory transactions exist.</div>
        @endif
    </div>
    <div class="col-md-5">
        <label class="form-label required">Warehouse Name</label>
        <input type="text" name="name" class="form-control" value="{{ old('name', $warehouse->name ?? '') }}" placeholder="e.g. Raw Material Warehouse" required>
    </div>
    <div class="col-md-2">
        <label class="form-label required">Status</label>
        <select name="status" class="form-select" required>
            <option value="Active" {{ $selectedStatus === 'Active' ? 'selected' : '' }}>Active</option>
            <option value="Inactive" {{ $selectedStatus === 'Inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
    </div>

    <div class="col-md-5">
        <label class="form-label required d-flex justify-content-between align-items-center">
            <span>Warehouse Type</span>
            <button type="button" class="btn btn-link btn-sm p-0 text-success text-decoration-none" id="toggleNewWhTypeBtn">
                <i class="bi bi-plus-circle me-1"></i>Add Type
            </button>
        </label>
        <select name="warehouse_type_id" id="whTypeSelect" class="form-select" required>
            <option value="">Select Warehouse Type</option>
            @foreach($warehouseTypes as $wt)
                <option value="{{ $wt->id }}"
                    data-type-name="{{ $wt->name }}"
                    data-prefix="WH-{{ \App\Models\Warehouse::codePrefixForType($wt->name) }}-"
                    {{ (string) $selectedTypeId === (string) $wt->id ? 'selected' : '' }}>
                    {{ $wt->name }} ({{ $wt->code }})
                </option>
            @endforeach
        </select>
        <div id="inlineNewWhTypeBox" class="mt-2 p-2 border rounded bg-light d-none">
            <div class="input-group input-group-sm">
                <input type="text" id="newWhTypeNameInput" class="form-control" placeholder="New Warehouse Type Name">
                <button type="button" class="btn btn-primary-sattva" id="saveNewWhTypeBtn" data-store-url="{{ route('masters.warehouses.types.store') }}">Save</button>
            </div>
            <div class="small mt-1 text-danger d-none" id="newWhTypeError"></div>
        </div>
    </div>

    <div class="col-md-4">
        <label class="form-label">Plant</label>
        <select name="plant_id" class="form-select">
            <option value="">None / Organization Level</option>
            @foreach($plants as $p)
                <option value="{{ $p->id }}" {{ (string) old('plant_id', $warehouse->plant_id ?? '') === (string) $p->id ? 'selected' : '' }}>
                    {{ $p->name }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="col-md-3">
        <label class="form-label">Storage Condition</label>
        <input type="text" name="storage_condition" class="form-control" value="{{ old('storage_condition', $warehouse->storage_condition ?? '') }}" placeholder="e.g. Ambient, Cool & Dry">
    </div>

    <div class="col-12">
        <label class="form-label">Description</label>
        <textarea name="description" rows="2" class="form-control" placeholder="General warehouse description">{{ old('description', $warehouse->description ?? '') }}</textarea>
    </div>

    <div class="col-12 mt-2">
        <hr class="my-1">
        <h6 class="fw-bold text-dark mt-2 mb-0 small">Address & Contact Details</h6>
    </div>

    <div class="col-md-6">
        <label class="form-label required">Address Line 1</label>
        <input type="text" name="address_line_1" class="form-control" value="{{ old('address_line_1', $warehouse->address_line_1 ?? $warehouse->address ?? '') }}" placeholder="Street / Building / Plot No." required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Address Line 2</label>
        <input type="text" name="address_line_2" class="form-control" value="{{ old('address_line_2', $warehouse->address_line_2 ?? '') }}" placeholder="Area / Industrial Estate / Landmark">
    </div>

    <div class="col-md-3">
        <label class="form-label required">Country</label>
        <select name="country" class="form-select" required>
            @foreach(['India', 'United States', 'United Kingdom', 'UAE', 'Germany', 'Singapore', 'Other'] as $c)
                <option value="{{ $c }}" {{ $selectedCountry === $c ? 'selected' : '' }}>{{ $c }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label required">State</label>
        <select name="state_id" class="form-select" data-searchable="1" required>
            <option value="">Select State</option>
            @foreach($states as $st)
                <option value="{{ $st->id }}" {{ (string) $selectedStateId === (string) $st->id ? 'selected' : '' }}>
                    {{ $st->state_name }} ({{ $st->gst_state_code }})
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label required">City</label>
        <input type="text" name="city" class="form-control" value="{{ old('city', $warehouse->city ?? '') }}" placeholder="City" required>
    </div>
    <div class="col-md-3">
        <label class="form-label">Pincode</label>
        <input type="text" name="pincode" class="form-control" value="{{ old('pincode', $warehouse->pincode ?? '') }}" placeholder="Postal Code">
    </div>

    <div class="col-md-4">
        <label class="form-label">Contact Person</label>
        <input type="text" name="contact_person" class="form-control" value="{{ old('contact_person', $warehouse->contact_person ?? '') }}" placeholder="Supervisor / In-charge">
    </div>
    <div class="col-md-4">
        <label class="form-label">Contact Number</label>
        <input type="text" name="contact_number" class="form-control" value="{{ old('contact_number', $warehouse->contact_number ?? '') }}" placeholder="Phone / Mobile">
    </div>
    <div class="col-md-4">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-control" value="{{ old('email', $warehouse->email ?? '') }}" placeholder="warehouse@example.com">
    </div>

    <div class="col-12 mt-2">
        <hr class="my-1">
        <h6 class="fw-bold text-dark mt-2 mb-0 small">Tracking & Storage Configuration</h6>
    </div>

    <div class="col-md-4">
        <label class="form-label required">Detailed Location Tracking</label>
        @if($trackingLocked)
            <input type="hidden" name="detailed_location_tracking" value="1">
            <select name="_detailed_location_tracking_display" id="whDetailedTrackingSelect" class="form-select" disabled>
                <option value="1" selected>Yes (Storage Location Hierarchy)</option>
            </select>
            <div class="form-text text-warning small fw-medium mt-1">
                <i class="bi bi-shield-lock me-1"></i>Cannot disable directly: {{ implode(' ', $disableBlockers) }}
            </div>
        @else
            <select name="detailed_location_tracking" id="whDetailedTrackingSelect" class="form-select" required>
                <option value="0" {{ $selectedTracking === '0' ? 'selected' : '' }}>No (Warehouse Level Only)</option>
                <option value="1" {{ $selectedTracking === '1' ? 'selected' : '' }}>Yes (Storage Location Hierarchy)</option>
            </select>
            <div class="form-text small">Controls whether storage location selection is required in stock transactions.</div>
        @endif
    </div>

    <div class="col-md-4">
        <label class="form-label">Storage Configuration Status</label>
        <input type="text" class="form-control bg-light" value="{{ $isEdit ? ($warehouse->storage_configuration_status ?? 'Not Configured') : 'Not Configured' }}" readonly>
        <div class="form-text small">System-managed via Location Structure & Generation modules.</div>
    </div>

    <div class="col-md-4">
        <label class="form-label">Default Warehouse</label>
        <select name="is_default" id="whDefaultSelect" class="form-select">
            <option value="0" {{ $selectedDefault === '0' ? 'selected' : '' }}>No</option>
            <option value="1" {{ $selectedDefault === '1' ? 'selected' : '' }}>Yes (Default Active Warehouse)</option>
        </select>
        <div class="form-text small">Only one active default warehouse is allowed; selecting Yes switches default automatically.</div>
    </div>

    @if($isEdit)
        <div class="col-12 {{ $showReasonOnLoad ? '' : 'd-none' }}" id="whChangeReasonWrap">
            <label class="form-label">Change Reason <span class="text-muted fw-normal">(logged in Warehouse Configuration History)</span></label>
            <input type="text" name="code_change_reason" id="whChangeReasonInput"
                class="form-control @error('code_change_reason') is-invalid @enderror"
                value="{{ old('code_change_reason', old('change_reason', '')) }}"
                placeholder="Optional reason for updating code, detailed location tracking, default setting, or status">
        </div>
    @endif

    <div class="col-12">
        <label class="form-label">Remarks</label>
        <textarea name="remarks" rows="2" class="form-control" placeholder="Additional operational remarks">{{ old('remarks', $warehouse->remarks ?? '') }}</textarea>
    </div>
</div>
