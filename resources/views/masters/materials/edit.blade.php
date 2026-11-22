@extends('layouts.app')
@section('title', 'Edit Material')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Edit Material: {{ $material->name }}</h2>
                <p class="page-subtitle">Update material properties and stock reorder parameters.</p>
            </div>
            <a href="{{ route('masters.materials.index') }}" class="btn btn-outline-secondary"><i
                    class="bi bi-arrow-left me-1"></i> Back</a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.materials.update', $material) }}" method="POST">
                    @csrf @method('PUT')
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Material Code</label>
                            <input type="text" class="form-control" value="{{ $material->material_code }}" disabled>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label required">Material Name</label>
                            <input type="text" name="name" class="form-control" value="{{ old('name', $material->name) }}"
                                required>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="form-label required">Material Category</label>
                            <select name="category_id" id="materialCategorySelect" class="form-select @error('category_id') is-invalid @enderror" required>
                                <option value="">Select Category</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->id }}" {{ (string) old('category_id', $material->category_id) === (string) $cat->id ? 'selected' : '' }}>
                                        {{ $cat->full_path }} ({{ $cat->code }})@if($cat->status !== 'Active') [Inactive]@endif
                                    </option>
                                @endforeach
                            </select>
                            @error('category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label required">Physical State (Type)</label>
                            <select name="material_type" class="form-select" required>
                                <option value="Solid" {{ $material->material_type === 'Solid' ? 'selected' : '' }}>Solid
                                </option>
                                <option value="Liquid" {{ $material->material_type === 'Liquid' ? 'selected' : '' }}>Liquid
                                </option>
                                <option value="Powder" {{ $material->material_type === 'Powder' ? 'selected' : '' }}>Powder
                                </option>
                                <option value="Gas" {{ $material->material_type === 'Gas' ? 'selected' : '' }}>Gas</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label required">Base Stock UOM</label>
                            <select name="base_uom_id" id="materialBaseUomSelect" class="form-select" required>
                                @foreach($uoms as $u)
                                    <option value="{{ $u->id }}" data-uom-precision="{{ $u->decimal_precision ?? 2 }}" {{ $material->base_uom_id == $u->id ? 'selected' : '' }}>
                                        {{ $u->display_label }}@if($u->status !== 'Active') (Inactive)@endif</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">HSN Code</label>
                            <input type="text" name="hsn_code" class="form-control"
                                value="{{ old('hsn_code', $material->hsn_code) }}">
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Minimum Stock</label>
                            <input type="number" step="0.01" name="min_stock" class="form-control"
                                value="{{ old('min_stock', $material->min_stock) }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Grade</label>
                            <input type="text" name="grade" class="form-control"
                                value="{{ old('grade', $material->grade) }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="Active" {{ $material->status === 'Active' ? 'selected' : '' }}>Active</option>
                                <option value="Inactive" {{ $material->status === 'Inactive' ? 'selected' : '' }}>Inactive
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Storage Conditions</label>
                        <textarea name="storage_condition" class="form-control"
                            rows="2">{{ old('storage_condition', $material->storage_condition ?? $material->storage_conditions) }}</textarea>
                    </div>

                    <div class="p-3 bg-light rounded border mb-3" id="categoryDefaultsPanel" style="display:none;">
                        <div class="small fw-semibold text-muted mb-2">Category Applicability Flags</div>
                        <div class="d-flex flex-wrap gap-2" id="categoryDefaultBadges"></div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_hazardous" value="1" id="isHaz" {{ $material->is_hazardous ? 'checked' : '' }}>
                                <label class="form-check-label" for="isHaz">Hazardous / Flammable Material</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <input type="hidden" name="qc_required" value="0">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="qc_required" value="1" id="materialQcRequired" {{ $material->qc_required ? 'checked' : '' }}>
                                <label class="form-check-label" for="materialQcRequired">QC Required <span class="text-muted small" id="materialQcHint"></span></label>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="{{ route('masters.materials.index') }}" class="btn btn-light">Cancel</a>
                        <button type="button" class="btn btn-primary-sattva"
                            onclick="confirmEdit('Do you want to update this Material?', this.closest('form'))">Save
                            Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
        (function () {
            const meta = @json($categoryMeta ?? []);
            const catSel = document.getElementById('materialCategorySelect');
            const uomSel = document.getElementById('materialBaseUomSelect');
            const panel = document.getElementById('categoryDefaultsPanel');
            const badgesEl = document.getElementById('categoryDefaultBadges');
            const qcChk = document.getElementById('materialQcRequired');
            const qcHint = document.getElementById('materialQcHint');
            if (!catSel) return;

            function applyCategoryMeta(suggestUom) {
                const info = meta[catSel.value];
                if (!info) {
                    panel.style.display = 'none';
                    return;
                }
                if (suggestUom && info.default_uom_id && uomSel && (!uomSel.value || uomSel.dataset.autoSuggested === '1')) {
                    if (uomSel.querySelector(`option[value="${info.default_uom_id}"]`)) {
                        uomSel.value = String(info.default_uom_id);
                        uomSel.dataset.autoSuggested = '1';
                    }
                }
                const flagNames = [
                    ['purchase_applicable', 'Purchase'],
                    ['production_consumption_applicable', 'Consumption'],
                    ['production_output_applicable', 'Output'],
                    ['inventory_applicable', 'Inventory'],
                    ['sales_applicable', 'Sales'],
                    ['qc_applicable', 'QC'],
                ];
                badgesEl.innerHTML = flagNames.map(([k, lbl]) => info[k]
                    ? `<span class="badge bg-success-subtle text-success border border-success-subtle">${lbl}: Yes</span>`
                    : `<span class="badge bg-light text-muted border">${lbl}: No</span>`).join('');
                panel.style.display = '';

                if (qcChk) {
                    if (!info.qc_applicable) {
                        qcChk.checked = false;
                        qcChk.disabled = true;
                        if (qcHint) qcHint.textContent = '(Disabled by Category QC Applicable = No)';
                    } else {
                        qcChk.disabled = false;
                        if (qcHint) qcHint.textContent = '';
                    }
                }
            }

            if (uomSel) {
                uomSel.addEventListener('change', function () { uomSel.dataset.autoSuggested = '0'; });
            }
            catSel.addEventListener('change', function () { applyCategoryMeta(true); });
            applyCategoryMeta(false);
        })();
    </script>
@endsection