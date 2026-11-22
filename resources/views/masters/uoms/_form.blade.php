@php
    $isEdit = isset($uom) && $uom->exists;
    $selectedType = old('uom_type', $isEdit ? $uom->resolved_uom_type : 'Weight');
    $selectedPrecision = (string) old('decimal_precision', $isEdit ? ($uom->decimal_precision ?? 2) : 2);
    $selectedStatus = old('status', $isEdit ? $uom->status : 'Active');
@endphp

<div class="mb-3">
    <label class="form-label required">UOM Name</label>
    <input type="text" name="uom_name" class="form-control @error('uom_name') is-invalid @enderror"
        value="{{ old('uom_name', $isEdit ? $uom->uom_name : '') }}" required maxlength="100"
        placeholder="e.g. Kilogram">
    @error('uom_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>

<div class="row g-2 mb-3">
    <div class="col-md-6">
        <label class="form-label required">UOM Code</label>
        <input type="text" name="uom_code" class="form-control @error('uom_code') is-invalid @enderror"
            value="{{ old('uom_code', $isEdit ? $uom->uom_code : '') }}" required maxlength="20"
            placeholder="e.g. KG">
        @error('uom_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label required">UOM Type</label>
        <select name="uom_type" class="form-select @error('uom_type') is-invalid @enderror" required>
            @foreach($uomTypes as $type)
                <option value="{{ $type }}" {{ $selectedType === $type ? 'selected' : '' }}>{{ $type }}</option>
            @endforeach
        </select>
        @error('uom_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

<div class="row g-2 mb-3">
    <div class="col-md-6">
        <label class="form-label required">Decimal Precision</label>
        <select name="decimal_precision" class="form-select @error('decimal_precision') is-invalid @enderror" required>
            @foreach($precisionOptions as $val => $label)
                <option value="{{ $val }}" {{ $selectedPrecision === (string) $val ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
        @error('decimal_precision')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label required">Status</label>
        <select name="status" class="form-select @error('status') is-invalid @enderror" data-keep-select="1" required>
            <option value="Active" {{ $selectedStatus === 'Active' ? 'selected' : '' }}>Active</option>
            <option value="Inactive" {{ $selectedStatus === 'Inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

<div class="mb-2">
    <label class="form-label">Description</label>
    <textarea name="description" class="form-control @error('description') is-invalid @enderror" rows="2" maxlength="500"
        placeholder="Optional description or usage notes">{{ old('description', $isEdit ? $uom->description : '') }}</textarea>
    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
