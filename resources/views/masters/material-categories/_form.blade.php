@php
    $isEdit = isset($materialCategory) && $materialCategory->exists;
    $selectedParent = old('parent_id', $isEdit ? $materialCategory->parent_id : '');
    $selectedDefaultUom = old('default_uom_id', $isEdit ? $materialCategory->default_uom_id : '');
    $selectedStatus = old('status', $isEdit ? $materialCategory->status : 'Active');
    $usedByMat = $isEdit && ($usedByMaterials ?? false);
    $allowCodeOverride = $isEdit && ($canOverrideCode ?? false);
@endphp

<div class="row g-3 mb-3">
    <div class="col-md-7">
        <label class="form-label required">Category Name</label>
        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
            value="{{ old('name', $isEdit ? $materialCategory->name : '') }}" required maxlength="100"
            placeholder="e.g. Raw Material">
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-5">
        <label class="form-label required">Category Code</label>
        <input type="text" name="code" id="mcCodeInput" class="form-control @error('code') is-invalid @enderror"
            value="{{ old('code', $isEdit ? $materialCategory->code : '') }}" required maxlength="30"
            data-original-code="{{ $isEdit ? $materialCategory->code : '' }}"
            {{ ($usedByMat && !$allowCodeOverride) ? 'readonly' : '' }}
            placeholder="e.g. RM">
        @if($usedByMat && !$allowCodeOverride)
            <div class="form-text text-warning-emphasis small">Locked: linked to materials (Override permission required to change).</div>
        @elseif($usedByMat && $allowCodeOverride)
            <div class="form-text text-muted small">Linked to materials: changing the code requires an Override reason.</div>
        @endif
        @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

@if($usedByMat && $allowCodeOverride)
    <div class="mb-3" id="mcOverrideReasonWrap" style="{{ old('code') && old('code') !== $materialCategory->code ? '' : 'display:none;' }}">
        <label class="form-label required text-warning-emphasis">Override Reason (Mandatory for Code Change)</label>
        <input type="text" name="override_reason" id="mcOverrideReasonInput"
            class="form-control @error('override_reason') is-invalid @enderror"
            value="{{ old('override_reason') }}" maxlength="500"
            placeholder="Explain why the category code is being modified">
        @error('override_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
@endif

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <label class="form-label">Parent Category</label>
        <select name="parent_id" class="form-select @error('parent_id') is-invalid @enderror">
            <option value="">None (Root Category)</option>
            @foreach($parentOptions as $opt)
                <option value="{{ $opt->id }}" {{ (string) $selectedParent === (string) $opt->id ? 'selected' : '' }}>
                    {{ $opt->full_path }} ({{ $opt->code }})@if($opt->status !== 'Active') [Inactive]@endif
                </option>
            @endforeach
        </select>
        @error('parent_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label">Default UOM <span class="text-muted small fw-normal">(suggestion only)</span></label>
        <select name="default_uom_id" class="form-select @error('default_uom_id') is-invalid @enderror">
            <option value="">None</option>
            @foreach($uoms as $u)
                <option value="{{ $u->id }}" {{ (string) $selectedDefaultUom === (string) $u->id ? 'selected' : '' }}>
                    {{ $u->display_label }}@if($u->status !== 'Active') (Inactive)@endif
                </option>
            @endforeach
        </select>
        @error('default_uom_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

<div class="mb-3">
    <label class="form-label">Description</label>
    <textarea name="description" class="form-control @error('description') is-invalid @enderror" rows="2" maxlength="1000"
        placeholder="Optional category notes">{{ old('description', $isEdit ? $materialCategory->description : '') }}</textarea>
    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>

<div class="mb-3">
    <label class="form-label required d-block mb-2">Applicability Flags</label>
    <div class="row g-2 p-3 bg-light rounded border mx-0">
        @foreach($flagFields as $field => $label)
            @php
                $defaultVal = ($field === 'inventory_applicable') ? 1 : 0;
                $checked = (bool) old($field, $isEdit ? $materialCategory->{$field} : $defaultVal);
            @endphp
            <div class="col-md-6">
                <input type="hidden" name="{{ $field }}" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="{{ $field }}" value="1"
                        id="mc_{{ $field }}" {{ $checked ? 'checked' : '' }}>
                    <label class="form-check-label" for="mc_{{ $field }}">{{ $label }}</label>
                </div>
            </div>
        @endforeach
    </div>
</div>

<div class="row g-3 mb-2">
    <div class="col-md-6">
        <label class="form-label required">Status</label>
        <select name="status" class="form-select @error('status') is-invalid @enderror" data-keep-select="1" required>
            <option value="Active" {{ $selectedStatus === 'Active' ? 'selected' : '' }}>Active</option>
            <option value="Inactive" {{ $selectedStatus === 'Inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

@if($usedByMat && $allowCodeOverride)
    <script>
        (function () {
            const codeInp = document.getElementById('mcCodeInput');
            const wrap = document.getElementById('mcOverrideReasonWrap');
            const reasonInp = document.getElementById('mcOverrideReasonInput');
            if (!codeInp || !wrap) return;
            const orig = (codeInp.dataset.originalCode || '').trim();
            codeInp.addEventListener('input', function () {
                const changed = codeInp.value.trim() !== orig;
                wrap.style.display = changed ? '' : 'none';
                if (reasonInp) reasonInp.required = changed;
            });
        })();
    </script>
@endif
