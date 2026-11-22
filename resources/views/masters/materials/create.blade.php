@extends('layouts.app')
@section('title', 'Add Material')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Add New Material</h2>
            <p class="page-subtitle">Register botanical raw materials, solvents or packaging.</p>
        </div>
        <a href="{{ route('masters.materials.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.materials.store') }}" method="POST">
                @csrf
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label required">Material Code</label>
                        <input type="text" name="material_code" class="form-control" required placeholder="e.g. RM-GARC-RIND">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label required">Material Name</label>
                        <input type="text" name="name" class="form-control" required placeholder="e.g. Garcinia Cambogia Raw Rind (Dry)">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label required">Material Category</label>
                        <select name="category_id" id="materialCategorySelect" class="form-select @error('category_id') is-invalid @enderror" required>
                            <option value="">Select Category</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" {{ (string) old('category_id') === (string) $cat->id ? 'selected' : '' }}>
                                    {{ $cat->full_path }} ({{ $cat->code }})
                                </option>
                            @endforeach
                        </select>
                        @error('category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label required">Physical State</label>
                        <select name="material_type" class="form-select" required>
                            @foreach(['Solid', 'Liquid', 'Powder', 'Gas'] as $pt)
                                <option value="{{ $pt }}" {{ old('material_type', 'Solid') === $pt ? 'selected' : '' }}>{{ $pt }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label required">Base Stock UOM</label>
                        <select name="base_uom_id" id="materialBaseUomSelect" class="form-select" required>
                            <option value="">Select UOM</option>
                            @foreach($uoms as $u)
                                <option value="{{ $u->id }}" data-uom-precision="{{ $u->decimal_precision ?? 2 }}" {{ (string) old('base_uom_id') === (string) $u->id ? 'selected' : '' }}>{{ $u->display_label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">HSN Code</label>
                        <input type="text" name="hsn_code" class="form-control" value="{{ old('hsn_code') }}" placeholder="e.g. 121190">
                    </div>
                </div>

                <div class="p-3 bg-light rounded border mb-3" id="categoryDefaultsPanel" style="display:none;">
                    <div class="small fw-semibold text-muted mb-2">Category Default Applicability Flags</div>
                    <div class="d-flex flex-wrap gap-2" id="categoryDefaultBadges"></div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Minimum Stock</label>
                        <input type="number" step="0.01" name="min_stock" class="form-control" placeholder="e.g. 500">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Reorder Level</label>
                        <input type="number" step="0.01" name="reorder_level" class="form-control" placeholder="e.g. 1000">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Storage Conditions</label>
                    <textarea name="storage_conditions" class="form-control" rows="2" placeholder="Store in ventilated dry warehouse away from moisture..."></textarea>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_hazardous" value="1" id="isHaz">
                            <label class="form-check-label" for="isHaz">Hazardous / Flammable Material</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <input type="hidden" name="qc_required" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="qc_required" value="1" id="materialQcRequired">
                            <label class="form-check-label" for="materialQcRequired">QC Required <span class="text-muted small" id="materialQcHint"></span></label>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('masters.materials.index') }}" class="btn btn-light">Cancel</a>
                    <button type="submit" class="btn btn-primary-sattva">Save Material</button>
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
        applyCategoryMeta(true);
    })();
</script>
@endsection