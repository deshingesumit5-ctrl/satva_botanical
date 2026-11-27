@extends('layouts.app')
@section('title', 'New Bulk Location Generation')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Generate Storage Locations</h2>
                <p class="page-subtitle">Select an active warehouse and confirmed structure to preview or start Initial / Incremental generation.</p>
            </div>
            <a href="{{ route('masters.bulk-locations.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        @if($errors->any())
            <div class="alert alert-danger mb-3">
                <ul class="mb-0 small">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.bulk-locations.store') }}" method="POST" id="bulkGenForm">
                    @csrf
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label required">Warehouse</label>
                            <select name="warehouse_id" id="bulkWarehouseSelect" class="form-select" required>
                                <option value="">Select Warehouse</option>
                                @foreach($warehouses as $w)
                                    <option value="{{ $w->id }}" {{ (string) old('warehouse_id', $selectedWhId) === (string) $w->id ? 'selected' : '' }}>
                                        {{ $w->code }} - {{ $w->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-5">
                            <label class="form-label required">Confirmed / Active Structure</label>
                            <select name="structure_id" id="bulkStructureSelect" class="form-select" required>
                                <option value="">Loading structures...</option>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label required">Generation Type</label>
                            <select name="generation_type" id="bulkGenTypeSelect" class="form-select" required>
                                <option value="Initial" {{ old('generation_type', 'Initial') === 'Initial' ? 'selected' : '' }}>Initial Generation (Full)</option>
                                <option value="Incremental" {{ old('generation_type') === 'Incremental' ? 'selected' : '' }}>Incremental Generation</option>
                            </select>
                        </div>
                    </div>

                    <div id="incrementalOptionsBox" class="row g-3 mb-3 p-3 border rounded bg-light d-none">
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
                            <input type="number" min="1" name="additional_count" id="bulkAdditionalCount" class="form-control" value="{{ old('additional_count', 5) }}">
                        </div>
                    </div>

                    <div id="bulkStructurePreviewBox" class="card border mb-3 d-none">
                        <div class="card-header bg-light py-2 fw-bold small text-uppercase">Configuration Preview Breakdown</div>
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
                        <textarea name="remarks" rows="2" class="form-control" placeholder="Notes for this generation run">{{ old('remarks') }}</textarea>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.bulk-locations.index') }}" class="btn btn-light">Cancel</a>
                        <button type="submit" name="action_mode" value="preview" data-draft-btn="1" class="btn btn-outline-success">Generate Preview</button>
                        <button type="submit" name="action_mode" value="start" data-primary-submit="1" class="btn btn-primary-sattva">Preview & Start Generation</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    (function() {
        const whSel = document.getElementById('bulkWarehouseSelect');
        const structSel = document.getElementById('bulkStructureSelect');
        const typeSel = document.getElementById('bulkGenTypeSelect');
        const incBox = document.getElementById('incrementalOptionsBox');
        const parentSel = document.getElementById('bulkParentLocationSelect');
        const childTypeSel = document.getElementById('bulkChildTypeSelect');
        const previewBox = document.getElementById('bulkStructurePreviewBox');
        const previewTbody = document.getElementById('bulkPreviewTbody');
        let cachedStructures = [];

        async function loadWhConfig() {
            if (!whSel || !whSel.value) return;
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
            }
            parentSel.innerHTML = '<option value="">Warehouse Root Level</option>';
            (data.parents || []).forEach(p => {
                const o = new Option(p.label, p.id);
                o.dataset.typeId = p.location_type_id;
                parentSel.add(o);
            });
            renderPreview();
            if (typeof window.initSattvaSelects === 'function') window.initSattvaSelects(document.getElementById('bulkGenForm'));
        }

        function renderPreview() {
            const s = cachedStructures.find(x => String(x.id) === String(structSel.value));
            if (!s) {
                previewBox.classList.add('d-none');
                return;
            }
            previewBox.classList.remove('d-none');
            previewTbody.innerHTML = (s.levels || []).map(l =>
                `<tr><td>${l.name}</td><td>${l.parent_name}</td><td class="text-end">${l.children_per_parent}</td><td class="text-end fw-semibold">${Number(l.expected_count).toLocaleString()}</td></tr>`
            ).join('');
            childTypeSel.innerHTML = '<option value="">Auto (First Matching Level)</option>';
            (s.levels || []).forEach(l => {
                childTypeSel.add(new Option(l.name, l.location_type_id));
            });
        }

        function toggleInc() {
            if (typeSel && incBox) {
                incBox.classList.toggle('d-none', typeSel.value !== 'Incremental');
            }
        }

        if (whSel) whSel.addEventListener('change', loadWhConfig);
        if (structSel) structSel.addEventListener('change', renderPreview);
        if (typeSel) typeSel.addEventListener('change', toggleInc);
        toggleInc();
        if (whSel && whSel.value) loadWhConfig();
    })();
    </script>
@endsection
