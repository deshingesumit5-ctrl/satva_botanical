@php
    $isEdit = isset($stage) && $stage->exists;
    $uid = $isEdit ? 'edit_' . $stage->id : 'create';
    $selectedParamIds = old('parameter_ids', $isEdit ? $stage->parameters->pluck('id')->all() : []);
    $selectedParamIds = array_map('intval', (array) $selectedParamIds);
    $qcVal = old('qc_available', $isEdit ? ($stage->qc_available ? '1' : '0') : '1');
    $multiVal = old('allow_multiple_entry', $isEdit ? (($stage->allow_multiple_entry ?? true) ? '1' : '0') : '1');
    $eqMandVal = old('equipment_mandatory', $isEdit ? (($stage->equipment_mandatory ?? true) ? '1' : '0') : '1');
    $moreOptionsId = 'stageMoreOptions_' . $uid;
    $paramBoxId = 'stageParamBox_' . $uid;
@endphp

<input type="hidden" name="has_parameter_ids" value="1">

<div class="row g-3">
    <div class="col-md-6 col-12">
        <label class="form-label required">Stage Name</label>
        <input type="text" name="stage_name" class="form-control @error('stage_name') is-invalid @enderror"
            value="{{ old('stage_name', $isEdit ? ($stage->stage_name ?? $stage->name) : '') }}"
            required placeholder="Stage Name">
        @error('stage_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6 col-12">
        <label class="form-label required">Stage Category</label>
        <select name="category" class="form-select @error('category') is-invalid @enderror" required>
            <option value="">-- Select --</option>
            @foreach(['Processing', 'Treatment', 'Separation', 'Drying'] as $cat)
                <option value="{{ $cat }}" {{ old('category', $isEdit ? $stage->category : '') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
            @endforeach
        </select>
        @error('category')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6 col-12">
        <label class="form-label required d-block">QC Required</label>
        <div class="d-flex align-items-center gap-4 pt-2">
            <div class="form-check">
                <input class="form-check-input" type="radio" name="qc_available" id="qcReqYes_{{ $uid }}" value="1" {{ (string) $qcVal === '1' ? 'checked' : '' }} required>
                <label class="form-check-label text-capitalize" for="qcReqYes_{{ $uid }}">Yes</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="qc_available" id="qcReqNo_{{ $uid }}" value="0" {{ (string) $qcVal === '0' ? 'checked' : '' }} required>
                <label class="form-check-label text-capitalize" for="qcReqNo_{{ $uid }}">No</label>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-12">
        <label class="form-label required d-block">Allow Multiple Entry</label>
        <div class="d-flex align-items-center gap-4 pt-2">
            <div class="form-check">
                <input class="form-check-input" type="radio" name="allow_multiple_entry" id="allowMultiYes_{{ $uid }}" value="1" {{ (string) $multiVal === '1' ? 'checked' : '' }} required>
                <label class="form-check-label text-capitalize" for="allowMultiYes_{{ $uid }}">Yes</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="allow_multiple_entry" id="allowMultiNo_{{ $uid }}" value="0" {{ (string) $multiVal === '0' ? 'checked' : '' }} required>
                <label class="form-check-label text-capitalize" for="allowMultiNo_{{ $uid }}">No</label>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-12">
        <label class="form-label required d-block">Equipment Mandatory</label>
        <div class="d-flex align-items-center gap-4 pt-2">
            <div class="form-check">
                <input class="form-check-input" type="radio" name="equipment_mandatory" id="eqMandYes_{{ $uid }}" value="1" {{ (string) $eqMandVal === '1' ? 'checked' : '' }} required>
                <label class="form-check-label text-capitalize" for="eqMandYes_{{ $uid }}">Yes</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="equipment_mandatory" id="eqMandNo_{{ $uid }}" value="0" {{ (string) $eqMandVal === '0' ? 'checked' : '' }} required>
                <label class="form-check-label text-capitalize" for="eqMandNo_{{ $uid }}">No</label>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-12">
        <label class="form-label">Input Type</label>
        <input type="text" name="input_type" class="form-control @error('input_type') is-invalid @enderror"
            value="{{ old('input_type', $isEdit ? $stage->input_type : '') }}" placeholder="Input Type">
        @error('input_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6 col-12">
        <label class="form-label">Output Type</label>
        <input type="text" name="output_type" class="form-control @error('output_type') is-invalid @enderror"
            value="{{ old('output_type', $isEdit ? $stage->output_type : '') }}" placeholder="Output Type">
        @error('output_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6 col-12">
        <label class="form-label">Remarks</label>
        <textarea name="description" class="form-control @error('description') is-invalid @enderror" rows="2"
            placeholder="Remarks">{{ old('description', $isEdit ? $stage->description : '') }}</textarea>
        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-12">
        <label class="form-label">Parameter</label>
        <div class="border rounded-3 p-2 bg-light-subtle" id="{{ $paramBoxId }}" data-stage-param-picker="1">
            <div class="d-flex flex-wrap gap-1 mb-2 stage-param-chips"></div>
            <input type="text" class="form-control form-control-sm mb-2 stage-param-search" placeholder="Search active parameters by name or UOM...">
            <div class="border rounded bg-white p-2 stage-param-list" style="max-height: 170px; overflow-y: auto;">
                @forelse($parameters ?? [] as $param)
                    @php
                        $isChecked = in_array((int) $param->id, $selectedParamIds, true);
                        $paramLabel = $param->name . ($param->uom ? ' (' . $param->uom . ')' : '');
                    @endphp
                    <div class="form-check py-1 border-bottom border-light stage-param-option" data-search="{{ strtolower($paramLabel) }}">
                        <input class="form-check-input stage-param-checkbox" type="checkbox"
                            name="parameter_ids[]" value="{{ $param->id }}"
                            id="stgParam_{{ $uid }}_{{ $param->id }}"
                            data-label="{{ $paramLabel }}"
                            {{ $isChecked ? 'checked' : '' }}>
                        <label class="form-check-label d-flex justify-content-between align-items-center w-100 text-capitalize" for="stgParam_{{ $uid }}_{{ $param->id }}" style="cursor: pointer;">
                            <span>{{ $param->name }}</span>
                            @if($param->uom)
                                <span class="badge bg-light text-secondary border small">{{ $param->uom }}</span>
                            @endif
                        </label>
                    </div>
                @empty
                    <div class="text-muted small py-2 text-center">No active parameters found.</div>
                @endforelse
            </div>
        </div>
        @error('parameter_ids')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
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
                <div class="col-md-6 col-12">
                    <label class="form-label">Stage Code</label>
                    @if($isEdit)
                        <input type="text" class="form-control" value="{{ $stage->stage_code ?? $stage->code }}" readonly disabled>
                    @else
                        <input type="text" name="stage_code" class="form-control" value="{{ old('stage_code') }}" placeholder="Auto-generated if blank">
                    @endif
                </div>
                <div class="col-md-6 col-12">
                    <label class="form-label">Default Equipment</label>
                    <select name="default_equipment_id" class="form-select">
                        <option value="">None / Select Equipment</option>
                        @foreach($equipments as $eq)
                            <option value="{{ $eq->id }}" {{ (string) old('default_equipment_id', $isEdit ? $stage->default_equipment_id : '') === (string) $eq->id ? 'selected' : '' }}>
                                {{ $eq->name }} ({{ $eq->code }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 col-12">
                    <label class="form-label">Default Duration</label>
                    <input type="number" name="default_duration" class="form-control" min="1"
                        value="{{ old('default_duration', $isEdit ? $stage->default_duration : '') }}" placeholder="e.g. 8">
                </div>
                <div class="col-md-4 col-12">
                    <label class="form-label">Duration UOM</label>
                    <select name="duration_uom" class="form-select">
                        <option value="Hours" {{ old('duration_uom', $isEdit ? $stage->duration_uom : 'Hours') === 'Hours' ? 'selected' : '' }}>Hours</option>
                        <option value="Minutes" {{ old('duration_uom', $isEdit ? $stage->duration_uom : 'Hours') === 'Minutes' ? 'selected' : '' }}>Minutes</option>
                    </select>
                </div>
                <div class="col-md-4 col-12">
                    <label class="form-label">Status</label>
                    <select name="status" data-keep-select="1" class="form-select">
                        <option value="Active" {{ old('status', $isEdit ? $stage->status : 'Active') === 'Active' ? 'selected' : '' }}>Active</option>
                        <option value="Inactive" {{ old('status', $isEdit ? $stage->status : 'Active') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">Instructions</label>
                <textarea name="instructions" class="form-control" rows="2" placeholder="Optional stage SOP instructions...">{{ old('instructions', $isEdit ? $stage->instructions : '') }}</textarea>
            </div>

            <div class="row g-2">
                <div class="col-md-4 col-12">
                    <input type="hidden" name="activity_required" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="activity_required" value="1" id="actReq_{{ $uid }}"
                            {{ old('activity_required', $isEdit ? $stage->activity_required : true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="actReq_{{ $uid }}">Activity Logging Required</label>
                    </div>
                </div>
                <div class="col-md-4 col-12">
                    <input type="hidden" name="material_input_required" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="material_input_required" value="1" id="matInReq_{{ $uid }}"
                            {{ old('material_input_required', $isEdit ? $stage->material_input_required : true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="matInReq_{{ $uid }}">Material Input Required</label>
                    </div>
                </div>
                <div class="col-md-4 col-12">
                    <input type="hidden" name="material_output_required" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="material_output_required" value="1" id="matOutReq_{{ $uid }}"
                            {{ old('material_output_required', $isEdit ? $stage->material_output_required : true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="matOutReq_{{ $uid }}">Material Output Required</label>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const box = document.getElementById('{{ $paramBoxId }}');
    if (!box || box.dataset.init === '1') return;
    box.dataset.init = '1';

    const searchInput = box.querySelector('.stage-param-search');
    const chipsWrap = box.querySelector('.stage-param-chips');
    const options = Array.from(box.querySelectorAll('.stage-param-option'));

    function renderChips() {
        chipsWrap.innerHTML = '';
        const checked = options
            .map(opt => opt.querySelector('.stage-param-checkbox'))
            .filter(cb => cb && cb.checked);

        if (checked.length === 0) {
            const hint = document.createElement('span');
            hint.className = 'text-muted small';
            hint.textContent = 'No parameters selected';
            chipsWrap.appendChild(hint);
            return;
        }

        checked.forEach(cb => {
            const chip = document.createElement('span');
            chip.className = 'badge bg-success-subtle text-success-emphasis border border-success-subtle d-inline-flex align-items-center gap-1 px-2 py-1';
            chip.innerHTML = `<span>${cb.dataset.label}</span><button type="button" class="btn-close btn-close-sm" style="font-size: 0.55rem;" aria-label="Remove"></button>`;
            chip.querySelector('button').addEventListener('click', function () {
                cb.checked = false;
                renderChips();
            });
            chipsWrap.appendChild(chip);
        });
    }

    searchInput.addEventListener('input', function () {
        const q = searchInput.value.trim().toLowerCase();
        options.forEach(opt => {
            const text = opt.dataset.search || '';
            opt.classList.toggle('d-none', q !== '' && !text.includes(q));
        });
    });

    options.forEach(opt => {
        const cb = opt.querySelector('.stage-param-checkbox');
        if (cb) {
            cb.addEventListener('change', renderChips);
        }
    });

    renderChips();
})();
</script>
