@php
    $isEdit = isset($locationType) && $locationType->exists;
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
    <div class="col-12">
        <h6 class="fw-bold text-dark small mb-0">A. Basic Information</h6>
    </div>

    <div class="col-md-3">
        <label class="form-label">Location Type ID</label>
        <input type="text" class="form-control bg-light fw-semibold"
            value="{{ $isEdit ? '#' . $locationType->id : 'Auto-generated' }}" readonly>
    </div>
    <div class="col-md-3">
        <label class="form-label required">Location Type Code</label>
        <input type="text" name="code" class="form-control text-uppercase"
            value="{{ old('code', $locationType->code ?? '') }}" placeholder="e.g. RACK, BIN, TANK" required>
    </div>
    <div class="col-md-4">
        <label class="form-label required">Location Type Name</label>
        <input type="text" name="name" class="form-control"
            value="{{ old('name', $locationType->name ?? '') }}" placeholder="e.g. Rack, Floor, Bin" required>
    </div>
    <div class="col-md-2">
        <label class="form-label required">Status</label>
        <select name="status" class="form-select" required>
            <option value="Active" {{ old('status', $locationType->status ?? 'Active') === 'Active' ? 'selected' : '' }}>Active</option>
            <option value="Inactive" {{ old('status', $locationType->status ?? 'Active') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
    </div>

    <div class="col-md-6">
        <label class="form-label">Parent Location Type</label>
        <select name="parent_location_type_id" class="form-select">
            <option value="">Warehouse (Root Level 0)</option>
            @foreach($parentCandidates as $pc)
                <option value="{{ $pc->id }}" {{ (string) old('parent_location_type_id', $locationType->parent_location_type_id ?? '') === (string) $pc->id ? 'selected' : '' }}>
                    {{ $pc->name }} ({{ $pc->code }}) — Seq {{ $pc->hierarchy_sequence }}{{ $pc->status !== 'Active' ? ' [Inactive]' : '' }}
                </option>
            @endforeach
        </select>
        <div class="form-text small">Warehouse is root Level 0. Only types with "Can Have Child Locations = Yes" appear here.</div>
    </div>

    <div class="col-md-6">
        <label class="form-label required">Default Hierarchy Sequence</label>
        <input type="number" name="hierarchy_sequence" min="1" max="50" class="form-control"
            value="{{ old('hierarchy_sequence', $locationType->hierarchy_sequence ?? 1) }}" required>
        <div class="form-text small">Default ordering inside storage hierarchies (can be tailored per warehouse).</div>
    </div>

    <div class="col-12">
        <label class="form-label">Description</label>
        <textarea name="description" rows="2" class="form-control" placeholder="Purpose of this storage level">{{ old('description', $locationType->description ?? '') }}</textarea>
    </div>

    <div class="col-12 mt-2">
        <hr class="my-1">
        <h6 class="fw-bold text-dark small mt-2 mb-0">B. Hierarchy & Inventory Settings</h6>
    </div>

    <div class="col-md-4">
        <label class="form-label required">Can Have Child Locations</label>
        <select name="can_have_children" class="form-select" required>
            <option value="1" {{ (string) old('can_have_children', ($locationType->can_have_children ?? true) ? '1' : '0') === '1' ? 'selected' : '' }}>Yes</option>
            <option value="0" {{ (string) old('can_have_children', ($locationType->can_have_children ?? true) ? '1' : '0') === '0' ? 'selected' : '' }}>No (Terminal Node)</option>
        </select>
    </div>

    <div class="col-md-4">
        <label class="form-label required">Allow Multiple Children</label>
        <select name="allow_multiple_children" class="form-select" required>
            <option value="1" {{ (string) old('allow_multiple_children', ($locationType->allow_multiple_children ?? true) ? '1' : '0') === '1' ? 'selected' : '' }}>Yes</option>
            <option value="0" {{ (string) old('allow_multiple_children', ($locationType->allow_multiple_children ?? true) ? '1' : '0') === '0' ? 'selected' : '' }}>No (Single Child Only)</option>
        </select>
    </div>

    <div class="col-md-4">
        <label class="form-label required">Allow Inventory Storage</label>
        <select name="allow_inventory_storage" class="form-select" required>
            <option value="1" {{ (string) old('allow_inventory_storage', ($locationType->allow_inventory_storage ?? false) ? '1' : '0') === '1' ? 'selected' : '' }}>Yes</option>
            <option value="0" {{ (string) old('allow_inventory_storage', ($locationType->allow_inventory_storage ?? false) ? '1' : '0') === '0' ? 'selected' : '' }}>No</option>
        </select>
    </div>

    <div class="col-12 mt-2">
        <hr class="my-1">
        <h6 class="fw-bold text-dark small mt-2 mb-0">C. Default Numbering Preferences</h6>
    </div>

    <div class="col-md-3">
        <label class="form-label">Default Prefix</label>
        <input type="text" name="default_numbering_prefix" class="form-control" maxlength="20"
            value="{{ old('default_numbering_prefix', $locationType->default_numbering_prefix ?? '') }}" placeholder="e.g. R, F, B">
    </div>
    <div class="col-md-4">
        <label class="form-label">Numbering Format</label>
        <select name="default_numbering_format" class="form-select">
            @foreach(\App\Models\LocationType::NUMBERING_FORMATS as $fmtKey => $fmtLabel)
                <option value="{{ $fmtKey }}" {{ old('default_numbering_format', $locationType->default_numbering_format ?? 'NUMERIC_PADDED') === $fmtKey ? 'selected' : '' }}>
                    {{ $fmtLabel }}
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label">Default Digits</label>
        <input type="number" name="default_digits" min="1" max="6" class="form-control"
            value="{{ old('default_digits', $locationType->default_digits ?? 2) }}">
    </div>
    <div class="col-md-2">
        <label class="form-label">Separator</label>
        <input type="text" name="default_separator" maxlength="5" class="form-control"
            value="{{ old('default_separator', $locationType->default_separator ?? '-') }}">
    </div>

    <div class="col-12">
        <label class="form-label">Remarks</label>
        <textarea name="remarks" rows="2" class="form-control" placeholder="Optional remarks">{{ old('remarks', $locationType->remarks ?? '') }}</textarea>
    </div>
</div>
