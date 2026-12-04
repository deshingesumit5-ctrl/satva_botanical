@php
    $isEdit = isset($location) && $location->exists;
    $initialStatus = $location->status ?? 'Active';
    $currentStatus = old('status', $initialStatus);
    $showDeactivationReason = $isEdit && $currentStatus === 'Inactive';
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

@if(!$isEdit && isset($warehouses) && $warehouses->isEmpty())
    <div class="alert alert-warning mb-3 small">
        <i class="bi bi-exclamation-triangle me-1"></i>
        No Active Warehouses currently have <strong>Detailed Location Tracking = Yes</strong>. Enable Detailed Location Tracking in Warehouse Master before creating storage locations.
    </div>
@endif

<div class="row g-3" id="locFormRoot"
    data-is-edit="{{ $isEdit ? '1' : '0' }}"
    data-initial-status="{{ $initialStatus }}"
    data-parent-candidates-base="{{ url('/masters/locations/parent-candidates') }}"
    data-next-code-url="{{ route('masters.locations.next-code') }}"
    data-initial-parent="{{ old('parent_location_id', $location->parent_location_id ?? '') }}">

    @if($isEdit)
        <div class="col-md-3">
            <label class="form-label">Location ID</label>
            <input type="text" class="form-control bg-light fw-semibold" value="#{{ $location->id }}" readonly>
        </div>
        <div class="col-md-5">
            <label class="form-label">Warehouse</label>
            <input type="text" class="form-control bg-light" value="{{ $location->warehouse?->code }} - {{ $location->warehouse?->name }}" readonly>
        </div>
        <div class="col-md-4">
            <label class="form-label">Location Type</label>
            <input type="text" class="form-control bg-light" value="{{ $location->locationType?->name ?? 'General' }}" readonly>
        </div>

        <div class="col-md-5">
            <label class="form-label">Parent Location</label>
            <input type="text" class="form-control bg-light" value="{{ $location->parent ? ($location->parent->location_code . ' — ' . $location->parent->name) : 'Warehouse Root' }}" readonly>
        </div>
        <div class="col-md-7">
            <label class="form-label">Hierarchy Path</label>
            <input type="text" class="form-control bg-light font-monospace small" value="{{ $location->full_hierarchy }}" readonly>
        </div>

        <div class="col-md-4">
            <label class="form-label">Location Code</label>
            <input type="text" name="location_code" id="locFormCodeInput" class="form-control bg-light fw-semibold"
                value="{{ $location->location_code }}" readonly>
        </div>
    @else
        <div class="col-md-4">
            <label class="form-label required">Warehouse</label>
            <select name="warehouse_id" id="locFormWarehouseSelect" class="form-select" required>
                <option value="">Select Active Warehouse</option>
                @foreach($warehouses as $w)
                    <option value="{{ $w->id }}"
                        data-code="{{ $w->code }}"
                        {{ (string) old('warehouse_id', $location->warehouse_id) === (string) $w->id ? 'selected' : '' }}>
                        {{ $w->code }} - {{ $w->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label required">Location Type</label>
            <select name="location_type_id" id="locFormTypeSelect" class="form-select" required>
                <option value="">Select Location Type</option>
                @foreach($locationTypes as $lt)
                    <option value="{{ $lt->id }}"
                        data-parent-type-id="{{ $lt->parent_location_type_id ?? '' }}"
                        data-allow-inv="{{ $lt->allow_inventory_storage ? '1' : '0' }}"
                        data-prefix="{{ $lt->default_numbering_prefix ?? '' }}"
                        data-digits="{{ $lt->default_digits ?? 2 }}"
                        data-format="{{ $lt->default_numbering_format ?? 'NUMERIC_PADDED' }}"
                        data-separator="{{ $lt->default_separator ?? '-' }}"
                        {{ (string) old('location_type_id', $location->location_type_id) === (string) $lt->id ? 'selected' : '' }}>
                        {{ $lt->name }} ({{ $lt->code }})
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" id="locFormParentLabel">Parent Location</label>
            <select name="parent_location_id" id="locFormParentSelect" class="form-select" data-searchable="1">
                <option value="">Warehouse (Root Level)</option>
                @foreach($parentCandidates as $pc)
                    <option value="{{ $pc->id }}"
                        data-code="{{ $pc->location_code }}"
                        data-type-id="{{ $pc->location_type_id ?? '' }}"
                        {{ (string) old('parent_location_id', $location->parent_location_id) === (string) $pc->id ? 'selected' : '' }}>
                        {{ $pc->location_code }} — {{ $pc->name }}{{ $pc->locationType ? ' (' . $pc->locationType->name . ')' : '' }}
                    </option>
                @endforeach
            </select>
            <div class="form-text small text-muted" id="locFormParentHint">Select Location Type to filter valid parents.</div>
        </div>

        <div class="col-md-4">
            <label class="form-label required">Location Code</label>
            <div class="input-group">
                <input type="text" name="location_code" id="locFormCodeInput" class="form-control"
                    value="{{ old('location_code', $location->location_code ?? '') }}"
                    placeholder="e.g. WH001-R01-B01" required>
                <button type="button" class="btn btn-outline-secondary" id="locAutoGenCodeBtn" title="Auto-generate next sequence code">
                    <i class="bi bi-magic me-1"></i> Auto-Generate
                </button>
            </div>
            <div class="form-text small text-muted" id="locCodePreviewHint">Next sequence preview appears after selecting Location Type.</div>
        </div>
    @endif

    <div class="col-md-5">
        <label class="form-label required">Location Name</label>
        <input type="text" name="name" class="form-control" value="{{ old('name', $location->name ?? '') }}" placeholder="e.g. Rack 01 Floor 01 Bin 01" required>
    </div>

    <div class="col-md-3">
        <label class="form-label required">Status</label>
        <select name="status" id="locFormStatusSelect" class="form-select" required>
            <option value="Active" {{ $currentStatus === 'Active' ? 'selected' : '' }}>Active</option>
            <option value="Inactive" {{ $currentStatus === 'Inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
    </div>

    @if(!$isEdit)
        <div class="col-md-4">
            <label class="form-label required">Inventory Storage Allowed</label>
            <select name="is_inventory_storage" id="locFormAllowInvSelect" class="form-select" required>
                <option value="1" {{ (string) old('is_inventory_storage', $location->is_inventory_storage ? '1' : '0') === '1' ? 'selected' : '' }}>Yes</option>
                <option value="0" {{ (string) old('is_inventory_storage', $location->is_inventory_storage ? '1' : '0') === '0' ? 'selected' : '' }}>No</option>
            </select>
            <div class="form-text small text-muted" id="locFormAllowInvHint"></div>
        </div>
    @else
        <div class="col-md-4">
            <label class="form-label">Inventory Storage Allowed</label>
            <input type="text" class="form-control bg-light" value="{{ $location->is_inventory_storage ? 'Yes' : 'No' }}" readonly>
        </div>
    @endif

    <div class="col-md-4">
        <label class="form-label">Capacity (Optional)</label>
        <input type="number" step="0.0001" min="0" name="capacity" id="locFormCapacityInput" class="form-control"
            value="{{ old('capacity', $location->capacity !== null ? (float) $location->capacity : '') }}" placeholder="e.g. 500">
    </div>
    <div class="col-md-4">
        <label class="form-label" id="locFormCapacityUomLabel">Capacity UOM</label>
        <select name="capacity_uom_id" id="locFormCapacityUomSelect" class="form-select">
            <option value="">None</option>
            @foreach($uoms as $u)
                <option value="{{ $u->id }}" {{ (string) old('capacity_uom_id', $location->capacity_uom_id) === (string) $u->id ? 'selected' : '' }}>
                    {{ $u->uom_name ?? $u->display_label }} ({{ $u->uom_code }})
                </option>
            @endforeach
        </select>
    </div>

    @if($isEdit)
        <div class="col-12 {{ $showDeactivationReason ? '' : 'd-none' }}" id="locDeactivationReasonBox">
            <label class="form-label {{ ($initialStatus === 'Active' && $currentStatus === 'Inactive') ? 'required' : '' }}" id="locDeactivationReasonLabel">Deactivation Reason</label>
            <input type="text" name="deactivation_reason" id="locDeactivationReasonInput" class="form-control"
                value="{{ old('deactivation_reason', $location->deactivation_reason ?? '') }}"
                placeholder="Enter mandatory reason for deactivating this storage location"
                {{ ($initialStatus === 'Active' && $currentStatus === 'Inactive') ? 'required' : '' }}>
        </div>
    @endif

    <div class="col-12">
        <label class="form-label">Remarks / Description</label>
        <textarea name="remarks" rows="2" class="form-control" placeholder="Notes or storage instructions">{{ old('remarks', $location->remarks ?? $location->description ?? '') }}</textarea>
    </div>
</div>

<script>
(function() {
    const root = document.getElementById('locFormRoot');
    if (!root) return;
    const form = root.closest('form');
    if (!form) return;

    const isEdit = root.dataset.isEdit === '1';
    const initialStatus = root.dataset.initialStatus || 'Active';

    // 1. Capacity & Capacity UOM conditional validation / state
    const capInput = document.getElementById('locFormCapacityInput');
    const capUomSel = document.getElementById('locFormCapacityUomSelect');
    const capUomLabel = document.getElementById('locFormCapacityUomLabel');

    function syncCapacityUom() {
        if (!capInput || !capUomSel || !capUomLabel) return;
        const raw = (capInput.value || '').trim();
        const num = parseFloat(raw);
        const isPositive = raw !== '' && !isNaN(num) && num > 0;

        if (raw === '') {
            capUomSel.value = '';
            capUomSel.required = false;
            capUomSel.disabled = true;
            capUomLabel.classList.remove('required');
        } else if (isPositive) {
            capUomSel.disabled = false;
            capUomSel.required = true;
            capUomLabel.classList.add('required');
        } else {
            capUomSel.disabled = false;
            capUomSel.required = false;
            capUomLabel.classList.remove('required');
        }
    }

    if (capInput) {
        capInput.addEventListener('input', syncCapacityUom);
        capInput.addEventListener('change', syncCapacityUom);
        syncCapacityUom();
    }

    // 2. Edit mode: conditional Deactivation Reason when switching Active -> Inactive
    const deactBox = document.getElementById('locDeactivationReasonBox');
    const deactInput = document.getElementById('locDeactivationReasonInput');
    const deactLabel = document.getElementById('locDeactivationReasonLabel');

    function getCurrentFormStatus() {
        const cb = form.querySelector('input[type="checkbox"][name="status"]');
        if (cb) return cb.checked ? 'Active' : 'Inactive';
        const sel = form.querySelector('select[name="status"]');
        return sel ? sel.value : initialStatus;
    }

    function syncDeactivationReason() {
        if (!isEdit || !deactBox || !deactInput || !deactLabel) return;
        const curStatus = getCurrentFormStatus();
        const switchingInactive = initialStatus === 'Active' && curStatus === 'Inactive';
        const showBox = curStatus === 'Inactive';

        deactBox.classList.toggle('d-none', !showBox);
        deactInput.disabled = !showBox;
        deactInput.required = switchingInactive;
        deactLabel.classList.toggle('required', switchingInactive);
    }

    if (isEdit) {
        form.addEventListener('change', function(e) {
            if (e.target && e.target.name === 'status') {
                syncDeactivationReason();
            }
        });
        syncDeactivationReason();
    }

    if (isEdit) {
        return;
    }

    // 3. Create mode: dynamic Parent Location loading, Inventory Storage sync, and Auto-Generate Code
    const whSel = document.getElementById('locFormWarehouseSelect');
    const typeSel = document.getElementById('locFormTypeSelect');
    const parentSel = document.getElementById('locFormParentSelect');
    const parentLabel = document.getElementById('locFormParentLabel');
    const parentHint = document.getElementById('locFormParentHint');
    const codeInput = document.getElementById('locFormCodeInput');
    const autoGenBtn = document.getElementById('locAutoGenCodeBtn');
    const codeHint = document.getElementById('locCodePreviewHint');
    const allowInvSel = document.getElementById('locFormAllowInvSelect');
    const allowInvHint = document.getElementById('locFormAllowInvHint');

    const parentBaseUrl = root.dataset.parentCandidatesBase || '/masters/locations/parent-candidates';
    const nextCodeUrl = root.dataset.nextCodeUrl || '/masters/locations/next-code';

    let userManuallyEditedCode = Boolean(codeInput && codeInput.value.trim() !== '');
    let parentAbort = null;
    let codeAbort = null;
    let selectedParentMeta = null;

    if (parentSel && parentSel.value) {
        const initOpt = parentSel.options[parentSel.selectedIndex];
        if (initOpt) {
            selectedParentMeta = { id: parentSel.value, label: initOpt.text };
        }
    }

    function syncAllowInventoryFromMeta(typeOpt, serverData) {
        if (!allowInvSel) return;
        const yesOpt = Array.from(allowInvSel.options).find(o => o.value === '1');
        const typeAllows = serverData && serverData.type_allows_inventory !== null && serverData.type_allows_inventory !== undefined
            ? Boolean(serverData.type_allows_inventory)
            : (typeOpt && typeOpt.value ? typeOpt.dataset.allowInv === '1' : true);

        const defaultAllow = serverData && serverData.allow_inventory_storage !== null && serverData.allow_inventory_storage !== undefined
            ? Boolean(serverData.allow_inventory_storage)
            : typeAllows;

        if (!typeAllows) {
            if (yesOpt) yesOpt.disabled = true;
            allowInvSel.value = '0';
            if (allowInvHint) {
                allowInvHint.textContent = 'Inventory storage is disabled for the selected Location Type.';
            }
        } else {
            if (yesOpt) yesOpt.disabled = false;
            if (typeOpt && typeOpt.value) {
                allowInvSel.value = defaultAllow ? '1' : '0';
            }
            if (allowInvHint) {
                allowInvHint.textContent = '';
            }
        }
    }

    function rebuildParentDropdown(parents, meta, preferredId = '') {
        if (!parentSel) return;
        const targetId = preferredId || parentSel.value || (selectedParentMeta ? selectedParentMeta.id : '');
        const requiresParent = Boolean(meta && meta.requires_parent);
        const isRootOnly = Boolean(meta && meta.is_root_only);
        const expectedName = meta && meta.expected_parent_type_name ? meta.expected_parent_type_name : '';

        parentSel.innerHTML = '';
        if (isRootOnly) {
            parentSel.add(new Option('Warehouse (Root Level)', ''));
            parentSel.value = '';
            parentSel.required = false;
            parentSel.disabled = false;
            if (parentLabel) parentLabel.classList.remove('required');
            if (parentHint) parentHint.textContent = 'Root-level Location Type — created directly under Warehouse.';
            selectedParentMeta = null;
            return;
        }

        parentSel.disabled = false;
        parentSel.add(new Option(requiresParent ? `Select ${expectedName || 'Parent Location'}` : 'Warehouse (Root Level)', ''));

        let foundTarget = false;
        (parents || []).forEach(p => {
            const opt = new Option(p.label, p.id);
            opt.dataset.code = p.location_code || '';
            opt.dataset.typeId = p.location_type_id || '';
            parentSel.add(opt);
            if (targetId && String(p.id) === String(targetId)) {
                foundTarget = true;
            }
        });

        if (targetId && !foundTarget && selectedParentMeta && String(selectedParentMeta.id) === String(targetId)) {
            const hiddenOpt = new Option(selectedParentMeta.label, selectedParentMeta.id);
            hiddenOpt.hidden = true;
            parentSel.add(hiddenOpt);
            foundTarget = true;
        }

        if (targetId && foundTarget) {
            parentSel.value = String(targetId);
            const selOpt = parentSel.options[parentSel.selectedIndex];
            selectedParentMeta = selOpt ? { id: selOpt.value, label: selOpt.text } : null;
        } else {
            parentSel.value = '';
            if (!targetId) {
                selectedParentMeta = null;
            }
        }

        parentSel.required = requiresParent;
        if (parentLabel) parentLabel.classList.toggle('required', requiresParent);

        if (parentHint) {
            if (requiresParent) {
                parentHint.textContent = parents && parents.length > 0
                    ? `Required parent type: ${expectedName || 'Configured parent'}. Type in dropdown to search.`
                    : `No active ${expectedName || 'parent'} locations found in this warehouse yet.`;
            } else {
                parentHint.textContent = 'Optional parent container (or Warehouse Root).';
            }
        }
    }

    async function fetchParentCandidates(query = '', preferredParentId = '') {
        const whId = whSel ? whSel.value : '';
        const typeId = typeSel ? typeSel.value : '';
        const typeOpt = typeSel && typeSel.selectedIndex >= 0 ? typeSel.options[typeSel.selectedIndex] : null;

        if (!whId) {
            rebuildParentDropdown([], { requires_parent: false, is_root_only: false }, '');
            syncAllowInventoryFromMeta(typeOpt, null);
            return;
        }

        if (parentAbort) parentAbort.abort();
        parentAbort = new AbortController();

        const qs = new URLSearchParams();
        if (query) qs.set('q', query);
        if (typeId) qs.set('location_type_id', typeId);
        if (typeOpt && typeOpt.dataset.parentTypeId) {
            qs.set('parent_location_type_id', typeOpt.dataset.parentTypeId);
        }
        const keepId = preferredParentId || (parentSel ? parentSel.value : '');
        if (keepId && !query) qs.set('selected_parent_id', keepId);

        const url = `${parentBaseUrl}/${encodeURIComponent(whId)}?${qs.toString()}`;
        const res = await fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: parentAbort.signal,
        });
        if (!res.ok) return;
        const data = await res.json();
        rebuildParentDropdown(data.parents || [], data, keepId);
        if (typeId) {
            syncAllowInventoryFromMeta(typeOpt, data);
        } else {
            syncAllowInventoryFromMeta(null, null);
        }
    }

    async function fetchAndApplyNextCode(forceFill = false) {
        const whId = whSel ? whSel.value : '';
        const typeId = typeSel ? typeSel.value : '';
        const parentId = parentSel ? parentSel.value : '';

        if (!whId || !typeId) {
            if (codeHint) codeHint.textContent = 'Select Warehouse and Location Type to preview next sequence code.';
            return;
        }

        if (codeAbort) codeAbort.abort();
        codeAbort = new AbortController();

        const qs = new URLSearchParams({
            warehouse_id: whId,
            location_type_id: typeId,
        });
        if (parentId) qs.set('parent_location_id', parentId);

        try {
            const res = await fetch(`${nextCodeUrl}?${qs.toString()}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: codeAbort.signal,
            });
            if (!res.ok) return;
            const data = await res.json();
            if (data.next_code) {
                if (codeHint) {
                    codeHint.textContent = `Next sequence: ${data.next_code}`;
                }
                if (codeInput && (forceFill || !userManuallyEditedCode || codeInput.value.trim() === '')) {
                    codeInput.value = data.next_code;
                    userManuallyEditedCode = false;
                }
            }
        } catch (err) {
            if (err.name === 'AbortError') return;
        }
    }

    if (parentSel) {
        parentSel._sattvaRemoteSearch = async function(query) {
            await fetchParentCandidates(query, '');
        };
        parentSel.addEventListener('change', function() {
            const opt = parentSel.options[parentSel.selectedIndex];
            selectedParentMeta = parentSel.value && opt ? { id: parentSel.value, label: opt.text } : null;
            fetchAndApplyNextCode(false);
        });
    }

    if (whSel) {
        whSel.addEventListener('change', async function() {
            selectedParentMeta = null;
            if (parentSel) parentSel.value = '';
            try {
                await fetchParentCandidates('', '');
            } catch (err) {
                if (err.name !== 'AbortError') console.error(err);
            }
            fetchAndApplyNextCode(false);
        });
    }

    if (typeSel) {
        typeSel.addEventListener('change', async function() {
            const typeOpt = typeSel.options[typeSel.selectedIndex];
            syncAllowInventoryFromMeta(typeOpt, null);
            try {
                await fetchParentCandidates('', parentSel ? parentSel.value : '');
            } catch (err) {
                if (err.name !== 'AbortError') console.error(err);
            }
            fetchAndApplyNextCode(false);
        });
    }

    if (codeInput) {
        codeInput.addEventListener('input', function(e) {
            if (e.isTrusted) {
                userManuallyEditedCode = codeInput.value.trim() !== '';
            }
        });
    }

    if (autoGenBtn) {
        autoGenBtn.addEventListener('click', function() {
            userManuallyEditedCode = false;
            fetchAndApplyNextCode(true);
        });
    }

    // Initial sync on modal/page load
    (async function initCreateForm() {
        const initParentId = root.dataset.initialParent || (parentSel ? parentSel.value : '');
        const initTypeOpt = typeSel && typeSel.selectedIndex >= 0 ? typeSel.options[typeSel.selectedIndex] : null;
        if (initTypeOpt && initTypeOpt.value) {
            syncAllowInventoryFromMeta(initTypeOpt, null);
            try {
                await fetchParentCandidates('', initParentId);
            } catch (err) {
                if (err.name !== 'AbortError') console.error(err);
            }
            fetchAndApplyNextCode(false);
        } else if (whSel && whSel.value) {
            try {
                await fetchParentCandidates('', initParentId);
            } catch (err) {
                if (err.name !== 'AbortError') console.error(err);
            }
        }
    })();
})();
</script>
