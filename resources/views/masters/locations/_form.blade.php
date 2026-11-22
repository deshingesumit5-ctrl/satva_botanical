@php
    $isEdit = isset($location) && $location->exists;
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

<div class="row g-3">
    @if($isEdit)
        <div class="col-md-4">
            <label class="form-label">Warehouse</label>
            <input type="text" class="form-control bg-light" value="{{ $location->warehouse?->code }} - {{ $location->warehouse?->name }}" readonly>
        </div>
        <div class="col-md-4">
            <label class="form-label">Location Type</label>
            <input type="text" class="form-control bg-light" value="{{ $location->locationType?->name ?? 'Manual / General' }}" readonly>
        </div>
        <div class="col-md-4">
            <label class="form-label">Parent Location</label>
            <input type="text" class="form-control bg-light" value="{{ $location->parent?->location_code ?? 'Warehouse Root' }}" readonly>
        </div>
    @else
        <div class="col-md-4">
            <label class="form-label required">Warehouse</label>
            <select name="warehouse_id" id="locFormWarehouseSelect" class="form-select" required>
                @foreach($warehouses as $w)
                    <option value="{{ $w->id }}" {{ (string) old('warehouse_id', $location->warehouse_id) === (string) $w->id ? 'selected' : '' }}>
                        {{ $w->code }} - {{ $w->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Location Type</label>
            <select name="location_type_id" class="form-select">
                <option value="">General / Unclassified</option>
                @foreach($locationTypes as $lt)
                    <option value="{{ $lt->id }}" {{ (string) old('location_type_id', $location->location_type_id) === (string) $lt->id ? 'selected' : '' }}>
                        {{ $lt->name }} ({{ $lt->code }})
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Parent Location</label>
            <select name="parent_location_id" id="locFormParentSelect" class="form-select" data-searchable="1">
                <option value="">Warehouse (Root Level)</option>
                @foreach($parentCandidates as $pc)
                    <option value="{{ $pc->id }}" {{ (string) old('parent_location_id', $location->parent_location_id) === (string) $pc->id ? 'selected' : '' }}>
                        {{ $pc->location_code }} — {{ $pc->name }}
                    </option>
                @endforeach
            </select>
        </div>
    @endif

    <div class="col-md-4">
        <label class="form-label {{ $isEdit ? 'required' : '' }}">Location Code</label>
        <input type="text" name="location_code" class="form-control"
            value="{{ old('location_code', $location->location_code ?? '') }}"
            placeholder="{{ $isEdit ? '' : 'Leave blank to auto-generate' }}" {{ $isEdit ? 'required' : '' }}>
    </div>

    <div class="col-md-5">
        <label class="form-label required">Location Name</label>
        <input type="text" name="name" class="form-control" value="{{ old('name', $location->name ?? '') }}" placeholder="e.g. Rack 01 Floor 01 Bin 01" required>
    </div>

    <div class="col-md-3">
        <label class="form-label required">Status</label>
        <select name="status" class="form-select" required>
            <option value="Active" {{ old('status', $location->status ?? 'Active') === 'Active' ? 'selected' : '' }}>Active</option>
            <option value="Inactive" {{ old('status', $location->status ?? 'Active') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
    </div>

    @if(!$isEdit)
        <div class="col-md-4">
            <label class="form-label">Inventory Storage Allowed</label>
            <select name="is_inventory_storage" class="form-select">
                <option value="1" {{ (string) old('is_inventory_storage', '1') === '1' ? 'selected' : '' }}>Yes</option>
                <option value="0" {{ (string) old('is_inventory_storage', '1') === '0' ? 'selected' : '' }}>No</option>
            </select>
        </div>
    @else
        <div class="col-md-4">
            <label class="form-label">Inventory Storage Allowed</label>
            <input type="text" class="form-control bg-light" value="{{ $location->is_inventory_storage ? 'Yes' : 'No' }}" readonly>
        </div>
    @endif

    <div class="col-md-4">
        <label class="form-label">Capacity (Optional)</label>
        <input type="number" step="0.0001" min="0" name="capacity" class="form-control" value="{{ old('capacity', $location->capacity ?? '') }}" placeholder="e.g. 500">
    </div>
    <div class="col-md-4">
        <label class="form-label">Capacity UOM</label>
        <select name="capacity_uom_id" class="form-select">
            <option value="">None</option>
            @foreach($uoms as $u)
                <option value="{{ $u->id }}" {{ (string) old('capacity_uom_id', $location->capacity_uom_id) === (string) $u->id ? 'selected' : '' }}>
                    {{ $u->uom_name ?? $u->display_label }} ({{ $u->uom_code }})
                </option>
            @endforeach
        </select>
    </div>

    <div class="col-12">
        <label class="form-label">Remarks / Description</label>
        <textarea name="remarks" rows="2" class="form-control" placeholder="Notes or storage instructions">{{ old('remarks', $location->remarks ?? $location->description ?? '') }}</textarea>
    </div>
</div>
