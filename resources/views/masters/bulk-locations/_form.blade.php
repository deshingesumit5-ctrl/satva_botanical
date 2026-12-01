@php
    $log = $log ?? null;
    $isEdit = $isEdit ?? false;
    $isPreviewEditable = $isPreviewEditable ?? true;
    $initialWhId = (string) old('warehouse_id', $selectedWhId ?? ($log?->warehouse_id ?? ''));
    $initialStructureId = (string) old('structure_id', $log?->structure_id ?? '');
    $initialGenType = (string) old('generation_type', $log?->generation_type ?? 'Initial');
    $initialParentId = (string) old('target_parent_location_id', $log?->target_parent_location_id ?? '');
    $initialChildTypeId = (string) old('target_location_type_id', $log?->target_location_type_id ?? '');
    $initialAdditionalCount = old('additional_count', $log?->additional_count ?? 5);
    $initialRemarks = old('remarks', $log?->remarks ?? '');
@endphp

@if($isEdit && !$isPreviewEditable)
    <div class="alert alert-info small mb-3">
        <i class="bi bi-info-circle me-1"></i>
        This generation run already has status <strong>{{ $log->status }}</strong>. Core hierarchy settings are locked to preserve generated locations; you can update Remarks below.
    </div>

    <div class="row g-3 mb-3 p-3 border rounded bg-light small">
        <div class="col-md-4">
            <span class="text-muted d-block">Generation Code</span>
            <strong class="text-dark">{{ $log->generation_code }}</strong>
        </div>
        <div class="col-md-4">
            <span class="text-muted d-block">Warehouse</span>
            <strong class="text-dark">{{ $log->warehouse?->code }} - {{ $log->warehouse?->name }}</strong>
        </div>
        <div class="col-md-4">
            <span class="text-muted d-block">Structure</span>
            <strong class="text-dark">{{ $log->structure?->configuration_name }} (V{{ $log->configuration_version }})</strong>
        </div>
        <div class="col-md-4">
            <span class="text-muted d-block">Generation Type</span>
            <strong class="text-dark">{{ $log->generation_type }} / {{ $log->generation_scope }}</strong>
        </div>
        <div class="col-md-4">
            <span class="text-muted d-block">Expected / Generated</span>
            <strong class="text-dark">{{ number_format($log->expected_count) }} / {{ number_format($log->generated_count) }}</strong>
        </div>
        <div class="col-md-4">
            <span class="text-muted d-block">Status</span>
            <span class="badge bg-success-subtle text-success">{{ $log->status }}</span>
        </div>
    </div>

    <div class="mb-3">
        <label class="form-label">Remarks</label>
        <textarea name="remarks" rows="3" class="form-control" placeholder="Notes for this generation run">{{ $initialRemarks }}</textarea>
    </div>

    <div class="d-flex justify-content-end gap-2 mt-4">
        <a href="{{ route('masters.bulk-locations.index') }}" class="btn btn-light">Cancel</a>
        <button type="submit" data-primary-submit="1" class="btn btn-primary-sattva">Save Changes</button>
    </div>
@else
    <div id="bulkGenConfigRoot"
        data-initial-structure="{{ $initialStructureId }}"
        data-initial-parent="{{ $initialParentId }}"
        data-initial-child-type="{{ $initialChildTypeId }}">
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label required">Warehouse</label>
                <select name="warehouse_id" id="bulkWarehouseSelect" class="form-select" required>
                    <option value="">Select Warehouse</option>
                    @foreach($warehouses as $w)
                        <option value="{{ $w->id }}" {{ $initialWhId === (string) $w->id ? 'selected' : '' }}>
                            {{ $w->code }} - {{ $w->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-5">
                <label class="form-label required">Confirmed / Active Structure</label>
                <select name="structure_id" id="bulkStructureSelect" class="form-select" required>
                    <option value="">Select Structure</option>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label required">Generation Type</label>
                <select name="generation_type" id="bulkGenTypeSelect" class="form-select" required>
                    <option value="Initial" {{ $initialGenType === 'Initial' ? 'selected' : '' }}>Initial Generation (Full)</option>
                    <option value="Incremental" {{ $initialGenType === 'Incremental' ? 'selected' : '' }}>Incremental Generation</option>
                </select>
            </div>
        </div>

        <div id="incrementalOptionsBox" class="row g-3 mb-3 p-3 border rounded bg-light {{ $initialGenType === 'Incremental' ? '' : 'd-none' }}">
            <div class="col-md-5">
                <label class="form-label">Parent Location (Optional for Root Level)</label>
                <select name="target_parent_location_id" id="bulkParentLocationSelect" class="form-select" data-searchable="1">
                    <option value="">Warehouse Root Level</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Child Location Type</label>
                <select name="target_location_type_id" id="bulkChildTypeSelect" class="form-select">
                    <option value="">Auto (First Child Level)</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label required">Additional Children Count</label>
                <input type="number" min="1" name="additional_count" id="bulkAdditionalCount" class="form-control" value="{{ $initialAdditionalCount }}">
            </div>
        </div>

        <div id="bulkStructurePreviewBox" class="card border mb-3 d-none">
            <div class="card-header bg-light py-2 fw-bold small">Configuration Preview Breakdown</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light small">
                        <tr><th>Location Type</th><th>Parent Level</th><th class="text-end">Children / Parent</th><th class="text-end">Expected Total</th></tr>
                    </thead>
                    <tbody id="bulkPreviewTbody"></tbody>
                </table>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label">Remarks</label>
            <textarea name="remarks" rows="2" class="form-control" placeholder="Notes for this generation run">{{ $initialRemarks }}</textarea>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-4">
            <a href="{{ route('masters.bulk-locations.index') }}" class="btn btn-light">Cancel</a>
            @if($isEdit)
                <button type="submit" name="action_mode" value="start" data-draft-btn="1" class="btn btn-outline-success">Save &amp; Start Generation</button>
                <button type="submit" name="action_mode" value="preview" data-primary-submit="1" class="btn btn-primary-sattva">Save Changes</button>
            @else
                <button type="submit" name="action_mode" value="preview" data-draft-btn="1" class="btn btn-outline-success">Generate Preview</button>
                <button type="submit" name="action_mode" value="start" data-primary-submit="1" class="btn btn-primary-sattva">Preview &amp; Start Generation</button>
            @endif
        </div>
    </div>

    <script>
    (function() {
        const rootEl = document.getElementById('bulkGenConfigRoot');
        const whSel = document.getElementById('bulkWarehouseSelect');
        const structSel = document.getElementById('bulkStructureSelect');
        const typeSel = document.getElementById('bulkGenTypeSelect');
        const incBox = document.getElementById('incrementalOptionsBox');
        const parentSel = document.getElementById('bulkParentLocationSelect');
        const childTypeSel = document.getElementById('bulkChildTypeSelect');
        const previewBox = document.getElementById('bulkStructurePreviewBox');
        const previewTbody = document.getElementById('bulkPreviewTbody');
        let cachedStructures = [];
        let applyInitialValues = true;

        async function loadWhConfig() {
            if (!whSel || !whSel.value) return;
            const initStruct = applyInitialValues ? (rootEl?.dataset.initialStructure || '') : '';
            const initParent = applyInitialValues ? (rootEl?.dataset.initialParent || '') : '';
            const initChildType = applyInitialValues ? (rootEl?.dataset.initialChildType || '') : '';

            const res = await fetch(`{{ url('/masters/bulk-locations/warehouse-config') }}/${whSel.value}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await res.json();
            cachedStructures = data.structures || [];
            structSel.innerHTML = '';
            if (cachedStructures.length === 0) {
                structSel.add(new Option('No Confirmed/Active Structure found', ''));
            } else {
                cachedStructures.forEach(s => {
                    structSel.add(new Option(`${s.code} - ${s.name} (V${s.version}, Expected: ${s.expected_count}, Existing: ${s.existing_count})`, s.id));
                });
                if (initStruct && Array.from(structSel.options).some(o => String(o.value) === String(initStruct))) {
                    structSel.value = initStruct;
                }
            }

            parentSel.innerHTML = '<option value="">Warehouse Root Level</option>';
            (data.parents || []).forEach(p => {
                const o = new Option(p.label, p.id);
                o.dataset.typeId = p.location_type_id;
                parentSel.add(o);
            });
            if (initParent && Array.from(parentSel.options).some(o => String(o.value) === String(initParent))) {
                parentSel.value = initParent;
            }

            renderPreview(initChildType);
            applyInitialValues = false;
            if (typeof window.initSattvaSelects === 'function') window.initSattvaSelects(document.getElementById('bulkGenForm'));
        }

        function renderPreview(preferredChildTypeId = '') {
            const s = cachedStructures.find(x => String(x.id) === String(structSel.value));
            if (!s) {
                previewBox.classList.add('d-none');
                return;
            }
            previewBox.classList.remove('d-none');
            previewTbody.innerHTML = (s.levels || []).map(l =>
                `<tr><td>${l.name}</td><td>${l.parent_name}</td><td class="text-end">${l.children_per_parent}</td><td class="text-end fw-semibold">${Number(l.expected_count).toLocaleString()}</td></tr>`
            ).join('');

            const prevChoice = preferredChildTypeId || childTypeSel.value;
            childTypeSel.innerHTML = '<option value="">Auto (First Matching Level)</option>';
            (s.levels || []).forEach(l => {
                childTypeSel.add(new Option(l.name, l.location_type_id));
            });
            if (prevChoice && Array.from(childTypeSel.options).some(o => String(o.value) === String(prevChoice))) {
                childTypeSel.value = prevChoice;
            }
        }

        function toggleInc() {
            if (typeSel && incBox) {
                incBox.classList.toggle('d-none', typeSel.value !== 'Incremental');
            }
        }

        if (whSel) whSel.addEventListener('change', loadWhConfig);
        if (structSel) structSel.addEventListener('change', () => renderPreview());
        if (typeSel) typeSel.addEventListener('change', toggleInc);
        toggleInc();
        if (whSel && whSel.value) loadWhConfig();
    })();
    </script>
@endif
