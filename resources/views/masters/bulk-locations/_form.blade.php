@php
    $log = $log ?? null;
    $isEdit = $isEdit ?? false;
    $isPreviewEditable = $isPreviewEditable ?? true;
    $generationCodeDisplay = $isEdit
        ? ($log?->generation_code ?? '')
        : ($nextGenerationCode ?? \App\Models\LocationGenerationLog::generateNextCode());
    $statusDisplay = $isEdit ? ($log?->status ?? 'Preview') : 'Draft';
    $statusBadgeClass = match ($statusDisplay) {
        'Completed' => 'bg-success-subtle text-success-emphasis',
        'Preview' => 'bg-info-subtle text-info-emphasis',
        'Queued', 'Processing' => 'bg-warning-subtle text-warning-emphasis',
        'Partially Failed', 'Failed' => 'bg-danger-subtle text-danger-emphasis',
        default => 'bg-secondary-subtle text-secondary-emphasis',
    };

    $initialWhId = (string) old('warehouse_id', $selectedWhId ?? ($log?->warehouse_id ?? ''));
    $initialStructureId = (string) old('structure_id', $log?->structure_id ?? '');
    $initialGenType = (string) old('generation_type', $selectedGenType ?? ($log?->generation_type ?? 'Initial'));
    $rawScope = (string) old('generation_scope', $log?->generation_scope ?? ($initialGenType === 'Incremental' ? 'Selected Parent Location' : 'Full Configuration'));
    $initialGenScope = $rawScope === 'Selected Parent' ? 'Selected Parent Location' : $rawScope;
    if ($initialGenType === 'Initial') {
        $initialGenScope = 'Full Configuration';
    }
    $initialParentId = (string) old('target_parent_location_id', $selectedParentId ?? ($log?->target_parent_location_id ?? ''));
    $initialChildTypeId = (string) old('target_location_type_id', $log?->target_location_type_id ?? '');
    $initialAdditionalCount = old('additional_count', $log?->additional_count ?? 5);
    $initialGenerateDescendants = (string) old('generate_descendants', $selectedGenerateDescendants ?? (isset($log) && $log->generate_descendants === false ? '0' : '1'));
    $initialStartingNumber = old('starting_number', $log?->starting_number ?? '');
    $initialRemarks = old('remarks', $log?->remarks ?? '');

    $selectedWarehouseObj = $warehouses->firstWhere('id', (int) $initialWhId) ?? ($log?->warehouse);
@endphp

@if($isEdit && !$isPreviewEditable)
    @php
        $lockedLevels = collect($log->level_progress_json ?? []);
        $lockedExisting = $log->existing_count !== null && ((int) $log->existing_count > 0 || $lockedLevels->isEmpty())
            ? (int) $log->existing_count
            : (int) $lockedLevels->sum('existing');
        $lockedNew = $log->new_count !== null && ((int) $log->new_count > 0 || (int) $log->expected_count === 0)
            ? (int) $log->new_count
            : ($log->generation_type === 'Incremental' ? (int) $log->expected_count : max(0, (int) $log->expected_count - $lockedExisting));
        $lockedScopeDisplay = $log->generation_scope === 'Selected Parent' ? 'Selected Parent Location' : $log->generation_scope;
        $lockedTypeDisplay = $log->generation_type === 'Initial'
            ? 'Initial Generation'
            : ($log->generation_type === 'Incremental' ? 'Incremental Generation' : $log->generation_type);
    @endphp

    <div class="alert alert-info small mb-3">
        <i class="bi bi-info-circle me-1"></i>
        This generation run already has status <strong>{{ $log->status }}</strong>. Core hierarchy settings are locked to preserve generated locations; you can update Remarks below.
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <label class="form-label">Generation ID</label>
            <input type="text" class="form-control fw-semibold" value="{{ $log->generation_code }}" readonly>
        </div>
        <div class="col-md-3">
            <label class="form-label">Generation Status</label>
            <div class="form-control d-flex align-items-center bg-light">
                <span class="badge {{ $statusBadgeClass }}">{{ $log->status }}</span>
            </div>
        </div>
        <div class="col-md-3">
            <label class="form-label">Generation Type</label>
            <input type="text" class="form-control" value="{{ $lockedTypeDisplay }}" readonly>
        </div>
        <div class="col-md-3">
            <label class="form-label">Generation Scope</label>
            <input type="text" class="form-control" value="{{ $lockedScopeDisplay }}" readonly>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-5">
            <label class="form-label">Warehouse</label>
            <input type="text" class="form-control" value="{{ $log->warehouse?->code }} - {{ $log->warehouse?->name }}" readonly>
        </div>
        <div class="col-md-3">
            <label class="form-label">Warehouse Code</label>
            <input type="text" class="form-control" value="{{ $log->warehouse?->code ?? '-' }}" readonly>
        </div>
        <div class="col-md-4">
            <label class="form-label">Warehouse Name</label>
            <input type="text" class="form-control" value="{{ $log->warehouse?->name ?? '-' }}" readonly>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-5">
            <label class="form-label">Configuration ID</label>
            <input type="text" class="form-control" value="{{ $log->structure?->configuration_code ?? '-' }}" readonly>
        </div>
        <div class="col-md-5">
            <label class="form-label">Configuration Name</label>
            <input type="text" class="form-control" value="{{ $log->structure?->configuration_name ?? '-' }}" readonly>
        </div>
        <div class="col-md-2">
            <label class="form-label">Configuration Version</label>
            <input type="text" class="form-control" value="V{{ $log->configuration_version }}" readonly>
        </div>
    </div>

    @if($log->generation_type === 'Incremental')
        <div class="row g-3 mb-3 p-3 border rounded bg-light">
            <div class="col-md-4">
                <label class="form-label">Parent Location</label>
                <input type="text" class="form-control" value="{{ $log->targetParentLocation ? $log->targetParentLocation->location_code . ' (' . ($log->targetParentLocation->locationType?->name ?? '-') . ')' : 'Warehouse Root Level' }}" readonly>
            </div>
            <div class="col-md-3">
                <label class="form-label">Location Type</label>
                <input type="text" class="form-control" value="{{ $log->targetLocationType?->name ?? '-' }}" readonly>
            </div>
            <div class="col-md-2">
                <label class="form-label">Number of Locations</label>
                <input type="text" class="form-control" value="{{ number_format((int) ($log->additional_count ?? 0)) }}" readonly>
            </div>
            <div class="col-md-2">
                <label class="form-label">Generate Descendants</label>
                <input type="text" class="form-control" value="{{ ($log->generate_descendants ?? true) ? 'Yes' : 'No' }}" readonly>
            </div>
            <div class="col-md-1">
                <label class="form-label">Start #</label>
                <input type="text" class="form-control" value="{{ $log->starting_number ?? '-' }}" readonly>
            </div>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <label class="form-label">Expected Location Count</label>
            <input type="text" class="form-control fw-semibold" value="{{ number_format((int) $log->expected_count) }}" readonly>
        </div>
        <div class="col-md-4">
            <label class="form-label">Existing Location Count</label>
            <input type="text" class="form-control fw-semibold" value="{{ number_format($lockedExisting) }}" readonly>
        </div>
        <div class="col-md-4">
            <label class="form-label">New Location Count</label>
            <input type="text" class="form-control fw-semibold text-success" value="{{ number_format($lockedNew) }}" readonly>
        </div>
    </div>

    @if($lockedLevels->isNotEmpty())
        <div class="card border mb-3">
            <div class="card-header bg-light py-2 fw-bold small">Generation Preview – Detail Grid</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead class="table-light small">
                        <tr>
                            <th>Sequence</th>
                            <th>Location Type</th>
                            <th>Parent Location Type</th>
                            <th class="text-end">Number of Children per Parent</th>
                            <th class="text-end">Expected Total Records</th>
                            <th class="text-end">Existing Records</th>
                            <th class="text-end">New Records</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($lockedLevels as $idx => $lp)
                            @php
                                $rowExpected = (int) ($lp['expected'] ?? 0);
                                $rowExisting = (int) ($lp['existing'] ?? 0);
                                $rowNew = isset($lp['new'])
                                    ? (int) $lp['new']
                                    : ($log->generation_type === 'Incremental' ? $rowExpected : max(0, $rowExpected - $rowExisting));
                            @endphp
                            <tr>
                                <td>{{ $lp['hierarchy_sequence'] ?? ($idx + 1) }}</td>
                                <td class="fw-semibold">{{ $lp['location_type_name'] ?? '-' }}</td>
                                <td>{{ $lp['parent_name'] ?? 'Warehouse (Root)' }}</td>
                                <td class="text-end">{{ number_format((int) ($lp['children_per_parent'] ?? 0)) }}</td>
                                <td class="text-end">{{ number_format($rowExpected) }}</td>
                                <td class="text-end">{{ number_format($rowExisting) }}</td>
                                <td class="text-end fw-semibold text-success">{{ number_format($rowNew) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td></td>
                            <td>Total</td>
                            <td></td>
                            <td></td>
                            <td class="text-end">{{ number_format((int) $lockedLevels->sum('expected')) }}</td>
                            <td class="text-end">{{ number_format((int) $lockedLevels->sum('existing')) }}</td>
                            <td class="text-end text-success">{{ number_format($lockedNew) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @endif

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
        data-initial-child-type="{{ $initialChildTypeId }}"
        data-initial-scope="{{ $initialGenScope }}"
        data-config-base-url="{{ url('/masters/bulk-locations/warehouse-config') }}">

        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label class="form-label">Generation ID</label>
                <input type="text" id="bulkGenCodeDisplay" class="form-control fw-semibold" value="{{ $generationCodeDisplay }}" readonly>
            </div>

            <div class="col-md-3">
                <label class="form-label">Generation Status</label>
                <div class="form-control d-flex align-items-center bg-light">
                    <span class="badge {{ $statusBadgeClass }}" id="bulkGenStatusBadge">{{ $statusDisplay }}</span>
                </div>
            </div>

            <div class="col-md-3">
                <label class="form-label required">Generation Type</label>
                <select name="generation_type" id="bulkGenTypeSelect" class="form-select" required>
                    <option value="Initial" {{ $initialGenType === 'Initial' ? 'selected' : '' }}>Initial Generation</option>
                    <option value="Incremental" {{ $initialGenType === 'Incremental' ? 'selected' : '' }}>Incremental Generation</option>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label required">Generation Scope</label>
                <select name="generation_scope" id="bulkGenScopeSelect" class="form-select" required>
                    <option value="Full Configuration" {{ $initialGenScope === 'Full Configuration' ? 'selected' : '' }}>Full Configuration</option>
                    <option value="Selected Parent Location" {{ $initialGenScope === 'Selected Parent Location' ? 'selected' : '' }}>Selected Parent Location</option>
                </select>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-5">
                <label class="form-label required">Warehouse</label>
                <select name="warehouse_id" id="bulkWarehouseSelect" class="form-select" required>
                    <option value="">Select Warehouse</option>
                    @if($isEdit && $log?->warehouse && !$warehouses->contains('id', $log->warehouse_id))
                        <option value="{{ $log->warehouse->id }}"
                            data-code="{{ $log->warehouse->code }}"
                            data-name="{{ $log->warehouse->name }}"
                            {{ $initialWhId === (string) $log->warehouse->id ? 'selected' : '' }}>
                            {{ $log->warehouse->code }} - {{ $log->warehouse->name }}
                        </option>
                    @endif
                    @foreach($warehouses as $w)
                        <option value="{{ $w->id }}"
                            data-code="{{ $w->code }}"
                            data-name="{{ $w->name }}"
                            {{ $initialWhId === (string) $w->id ? 'selected' : '' }}>
                            {{ $w->code }} - {{ $w->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label">Warehouse Code</label>
                <input type="text" id="bulkWarehouseCodeDisplay" class="form-control" value="{{ $selectedWarehouseObj?->code ?? '' }}" placeholder="-" readonly>
            </div>

            <div class="col-md-4">
                <label class="form-label">Warehouse Name</label>
                <input type="text" id="bulkWarehouseNameDisplay" class="form-control" value="{{ $selectedWarehouseObj?->name ?? '' }}" placeholder="-" readonly>
            </div>
        </div>

        <div class="row g-3 mb-3" id="bulkStructureRow">
            <div class="col-md-5">
                <label class="form-label required" id="bulkStructureLabel">Configuration ID</label>
                <select name="structure_id" id="bulkStructureSelect" class="form-select" required>
                    <option value="">Select Structure</option>
                </select>
                <div class="form-text small text-muted" id="bulkStructureHelp">Note: Selected configuration must be Confirmed or Active when Generate Descendants = Yes.</div>
            </div>

            <div class="col-md-5">
                <label class="form-label">Configuration Name</label>
                <input type="text" id="bulkConfigNameDisplay" class="form-control" value="" placeholder="-" readonly>
            </div>

            <div class="col-md-2">
                <label class="form-label">Configuration Version</label>
                <input type="text" id="bulkConfigVersionDisplay" class="form-control" value="" placeholder="-" readonly>
            </div>
        </div>

        <div id="incrementalOptionsBox" class="row g-3 mb-3 p-3 border rounded bg-light {{ $initialGenType === 'Incremental' ? '' : 'd-none' }}">
            <div class="col-md-4">
                <label class="form-label {{ $initialGenScope === 'Selected Parent Location' ? 'required' : '' }}" id="bulkParentLocationLabel">Parent Location</label>
                <select name="target_parent_location_id" id="bulkParentLocationSelect" class="form-select" data-searchable="1">
                    <option value="">Select Parent Location</option>
                </select>
                <div class="form-text small text-muted" id="bulkParentHint"></div>
            </div>
            <div class="col-md-3">
                <label class="form-label required">Location Type</label>
                <select name="target_location_type_id" id="bulkChildTypeSelect" class="form-select">
                    <option value="">Auto (First Valid Level)</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label required">Number of Locations</label>
                <input type="number" min="1" name="additional_count" id="bulkAdditionalCount" class="form-control" value="{{ $initialAdditionalCount }}">
            </div>
            <div class="col-md-2">
                <label class="form-label required">Generate Descendants</label>
                <select name="generate_descendants" id="bulkGenDescendantsSelect" class="form-select">
                    <option value="1" {{ $initialGenerateDescendants === '1' ? 'selected' : '' }}>Yes</option>
                    <option value="0" {{ $initialGenerateDescendants === '0' ? 'selected' : '' }}>No</option>
                </select>
            </div>
            <div class="col-md-1">
                <label class="form-label">Start #</label>
                <input type="text" name="starting_number" id="bulkStartingNumberDisplay" class="form-control bg-white fw-semibold" value="{{ $initialStartingNumber }}" placeholder="-" readonly>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label">Expected Location Count</label>
                <input type="text" id="bulkExpectedCountDisplay" class="form-control fw-semibold" value="0" readonly>
            </div>
            <div class="col-md-4">
                <label class="form-label">Existing Location Count</label>
                <input type="text" id="bulkExistingCountDisplay" class="form-control fw-semibold" value="0" readonly>
            </div>
            <div class="col-md-4">
                <label class="form-label">New Location Count</label>
                <input type="text" id="bulkNewCountDisplay" class="form-control fw-semibold text-success" value="0" readonly>
            </div>
        </div>

        <div id="bulkStructurePreviewBox" class="card border mb-3 d-none">
            <div class="card-header bg-light py-2 fw-bold small">Generation Preview – Detail Grid</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead class="table-light small">
                        <tr>
                            <th>Sequence</th>
                            <th>Location Type</th>
                            <th>Parent Location Type</th>
                            <th class="text-end">Number of Children per Parent</th>
                            <th class="text-end">Expected Total Records</th>
                            <th class="text-end">Existing Records</th>
                            <th class="text-end">New Records</th>
                        </tr>
                    </thead>
                    <tbody id="bulkPreviewTbody"></tbody>
                    <tfoot class="table-light fw-bold" id="bulkPreviewTfoot">
                        <tr>
                            <td></td>
                            <td>Total</td>
                            <td></td>
                            <td></td>
                            <td class="text-end" id="bulkPreviewTotalExpected">0</td>
                            <td class="text-end" id="bulkPreviewTotalExisting">0</td>
                            <td class="text-end text-success" id="bulkPreviewTotalNew">0</td>
                        </tr>
                    </tfoot>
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
        if (!rootEl) return;

        const whSel = document.getElementById('bulkWarehouseSelect');
        const whCodeDisp = document.getElementById('bulkWarehouseCodeDisplay');
        const whNameDisp = document.getElementById('bulkWarehouseNameDisplay');
        const structLabel = document.getElementById('bulkStructureLabel');
        const structSel = document.getElementById('bulkStructureSelect');
        const cfgNameDisp = document.getElementById('bulkConfigNameDisplay');
        const cfgVerDisp = document.getElementById('bulkConfigVersionDisplay');
        const typeSel = document.getElementById('bulkGenTypeSelect');
        const scopeSel = document.getElementById('bulkGenScopeSelect');
        const incBox = document.getElementById('incrementalOptionsBox');
        const parentLabel = document.getElementById('bulkParentLocationLabel');
        const parentSel = document.getElementById('bulkParentLocationSelect');
        const parentHint = document.getElementById('bulkParentHint');
        const childTypeSel = document.getElementById('bulkChildTypeSelect');
        const addCountInp = document.getElementById('bulkAdditionalCount');
        const genDescSel = document.getElementById('bulkGenDescendantsSelect');
        const startNumDisp = document.getElementById('bulkStartingNumberDisplay');
        const expectedDisp = document.getElementById('bulkExpectedCountDisplay');
        const existingDisp = document.getElementById('bulkExistingCountDisplay');
        const newDisp = document.getElementById('bulkNewCountDisplay');
        const previewBox = document.getElementById('bulkStructurePreviewBox');
        const previewTbody = document.getElementById('bulkPreviewTbody');
        const previewTfoot = document.getElementById('bulkPreviewTfoot');
        const totalExpectedEl = document.getElementById('bulkPreviewTotalExpected');
        const totalExistingEl = document.getElementById('bulkPreviewTotalExisting');
        const totalNewEl = document.getElementById('bulkPreviewTotalNew');
        const baseConfigUrl = rootEl.dataset.configBaseUrl || '{{ url('/masters/bulk-locations/warehouse-config') }}';

        let cachedStructures = [];
        let cachedParents = [];
        let cachedLocationTypes = [];
        let cachedChildCountsByType = {};
        let parentsTotal = 0;
        let parentsHasMore = false;
        let selectedParentMeta = null;
        let applyInitialValues = true;
        let configFetchController = null;
        let parentSearchController = null;

        function escapeHtml(val) {
            return String(val ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function formatNum(val) {
            return Number(val || 0).toLocaleString();
        }

        function getSelectedStructure() {
            return cachedStructures.find(x => String(x.id) === String(structSel.value)) || null;
        }

        function syncWarehouseDisplays() {
            const opt = whSel.options[whSel.selectedIndex];
            if (!whSel.value || !opt) {
                whCodeDisp.value = '';
                whNameDisp.value = '';
                return;
            }
            whCodeDisp.value = opt.dataset.code || '';
            whNameDisp.value = opt.dataset.name || '';
        }

        function syncStructureDisplays() {
            const s = getSelectedStructure();
            if (!s) {
                cfgNameDisp.value = '';
                cfgVerDisp.value = '';
                return;
            }
            cfgNameDisp.value = s.name || '';
            cfgVerDisp.value = s.version ? ('V' + s.version) : '';
        }

        function rebuildParentOptions(preferredParentId = '') {
            const targetId = preferredParentId || parentSel.value || (selectedParentMeta ? selectedParentMeta.id : '');
            const scopeVal = scopeSel.value;
            parentSel.innerHTML = '';

            if (scopeVal === 'Selected Parent Location') {
                parentSel.add(new Option('Select Parent Location', ''));
                parentSel.add(new Option('Warehouse Root Level (Full Configuration)', '__WAREHOUSE_ROOT__'));
            } else {
                parentSel.add(new Option('Warehouse Root Level', ''));
            }

            let foundTarget = false;
            cachedParents.forEach(p => {
                const opt = new Option(p.label, p.id);
                opt.dataset.typeId = p.location_type_id;
                parentSel.add(opt);
                if (targetId && String(p.id) === String(targetId)) {
                    foundTarget = true;
                }
            });

            if (targetId && !foundTarget && selectedParentMeta && String(selectedParentMeta.id) === String(targetId)) {
                const hiddenOpt = new Option(selectedParentMeta.label, selectedParentMeta.id);
                hiddenOpt.dataset.typeId = selectedParentMeta.typeId || '';
                hiddenOpt.hidden = true;
                parentSel.add(hiddenOpt);
                foundTarget = true;
            }

            if (targetId && foundTarget) {
                parentSel.value = String(targetId);
                const selOpt = parentSel.options[parentSel.selectedIndex];
                if (selOpt && selOpt.value) {
                    selectedParentMeta = {
                        id: selOpt.value,
                        label: selOpt.text,
                        typeId: selOpt.dataset.typeId || '',
                    };
                }
            } else {
                parentSel.value = '';
                if (!targetId) {
                    selectedParentMeta = null;
                }
            }

            updateParentHint();
        }

        function updateParentHint() {
            if (!parentHint) return;
            if (scopeSel.value === 'Full Configuration') {
                parentHint.textContent = 'Generating at Warehouse Root level (Full Configuration scope).';
                return;
            }
            if (parentsHasMore) {
                parentHint.textContent = `Showing ${cachedParents.length} of ${formatNum(parentsTotal)} parent locations — search inside the dropdown to filter all records.`;
            } else if (parentsTotal > 0) {
                parentHint.textContent = `${formatNum(parentsTotal)} eligible parent location(s) in this structure.`;
            } else {
                parentHint.textContent = 'No active parent locations found for this structure yet.';
            }
        }

        function isGenerateDescendantsEnabled() {
            return typeSel.value === 'Initial' || !genDescSel || genDescSel.value !== '0';
        }

        function getValidIncrementalChildLevels(structure) {
            const generateDesc = isGenerateDescendantsEnabled();
            const levels = structure
                ? (structure.levels || []).slice().sort((a, b) => Number(a.hierarchy_sequence) - Number(b.hierarchy_sequence))
                : [];

            if (scopeSel.value === 'Full Configuration') {
                const structMatches = levels.filter(l => !l.parent_location_type_id);
                if (generateDesc || structMatches.length > 0) {
                    return structMatches;
                }
                return cachedLocationTypes
                    .filter(lt => !lt.parent_location_type_id)
                    .map(lt => ({
                        hierarchy_sequence: lt.hierarchy_sequence || 1,
                        location_type_id: lt.id,
                        name: lt.name,
                        parent_location_type_id: null,
                        parent_name: 'Warehouse (Root)',
                        starting_number: 1,
                        existing_count: 0,
                    }));
            }

            if (!parentSel.value) {
                return [];
            }

            const selOpt = parentSel.options[parentSel.selectedIndex];
            const parentTypeId = selOpt?.dataset?.typeId || selectedParentMeta?.typeId || '';
            if (!parentTypeId) {
                return [];
            }
            const structMatches = levels.filter(l => String(l.parent_location_type_id || '') === String(parentTypeId));
            if (generateDesc || structMatches.length > 0) {
                return structMatches;
            }
            return cachedLocationTypes
                .filter(lt => String(lt.parent_location_type_id || '') === String(parentTypeId))
                .map(lt => ({
                    hierarchy_sequence: lt.hierarchy_sequence || 1,
                    location_type_id: lt.id,
                    name: lt.name,
                    parent_location_type_id: lt.parent_location_type_id,
                    parent_name: (cachedLocationTypes.find(x => String(x.id) === String(parentTypeId))?.name) || 'Parent',
                    starting_number: 1,
                    existing_count: 0,
                }));
        }

        function syncStartingNumberDisplay() {
            if (!startNumDisp) return;
            if (typeSel.value !== 'Incremental' || !childTypeSel || !childTypeSel.value) {
                startNumDisp.value = '';
                return;
            }
            const s = getSelectedStructure();
            const validLevels = getValidIncrementalChildLevels(s);
            const targetLevel = validLevels.find(l => String(l.location_type_id) === String(childTypeSel.value));
            const baseStart = targetLevel && targetLevel.starting_number ? Number(targetLevel.starting_number) : 1;
            const existingUnderParent = Number(cachedChildCountsByType[String(childTypeSel.value)] || 0);
            startNumDisp.value = String(baseStart + existingUnderParent);
        }

        function populateChildTypes(preferredChildTypeId = '') {
            const s = getSelectedStructure();
            const generateDesc = isGenerateDescendantsEnabled();
            const prevChoice = preferredChildTypeId || childTypeSel.value;
            const validLevels = getValidIncrementalChildLevels(s);

            childTypeSel.innerHTML = '';
            if (!s && generateDesc) {
                childTypeSel.add(new Option('Select Structure first', ''));
                syncStartingNumberDisplay();
                return;
            }

            if (typeSel.value === 'Incremental' && scopeSel.value === 'Selected Parent Location' && !parentSel.value) {
                childTypeSel.add(new Option('Select Parent Location first', ''));
                syncStartingNumberDisplay();
                return;
            }

            if (validLevels.length === 0) {
                childTypeSel.add(new Option('No valid child level configured', ''));
                syncStartingNumberDisplay();
                return;
            }

            validLevels.forEach(l => {
                childTypeSel.add(new Option(l.name, l.location_type_id));
            });

            if (prevChoice && Array.from(childTypeSel.options).some(o => String(o.value) === String(prevChoice))) {
                childTypeSel.value = String(prevChoice);
            } else {
                childTypeSel.value = String(validLevels[0].location_type_id);
            }
            syncStartingNumberDisplay();
        }

        function syncTypeAndScopeUI(isInitialLoad = false) {
            const isIncremental = typeSel.value === 'Incremental';
            const selectedParentOpt = Array.from(scopeSel.options).find(o => o.value === 'Selected Parent Location');

            if (isIncremental) {
                if (selectedParentOpt) selectedParentOpt.disabled = false;
                if (!isInitialLoad && scopeSel.dataset.lastType !== 'Incremental') {
                    scopeSel.value = 'Selected Parent Location';
                }
                incBox.classList.remove('d-none');
                addCountInp.required = true;
            } else {
                if (selectedParentOpt) selectedParentOpt.disabled = true;
                scopeSel.value = 'Full Configuration';
                incBox.classList.add('d-none');
                addCountInp.required = false;
            }
            scopeSel.dataset.lastType = typeSel.value;

            const needsStructure = !isIncremental || isGenerateDescendantsEnabled();
            if (structSel) structSel.required = needsStructure;
            if (structLabel) structLabel.classList.toggle('required', needsStructure);

            const isSelectedParentScope = isIncremental && scopeSel.value === 'Selected Parent Location';
            parentSel.required = isSelectedParentScope;
            if (parentLabel) {
                parentLabel.classList.toggle('required', isSelectedParentScope);
            }
            if (isIncremental && scopeSel.value === 'Full Configuration') {
                selectedParentMeta = null;
                parentSel.value = '';
            }
            rebuildParentOptions();
        }

        function renderPreview(preferredChildTypeId = '') {
            syncStructureDisplays();
            const s = getSelectedStructure();
            const generateDesc = isGenerateDescendantsEnabled();

            if (typeSel.value === 'Incremental') {
                populateChildTypes(preferredChildTypeId);
            } else {
                syncStartingNumberDisplay();
            }

            if (!s && generateDesc) {
                previewBox.classList.add('d-none');
                expectedDisp.value = '0';
                existingDisp.value = '0';
                newDisp.value = '0';
                totalExpectedEl.textContent = '0';
                totalExistingEl.textContent = '0';
                totalNewEl.textContent = '0';
                return;
            }

            previewBox.classList.remove('d-none');
            const levels = s
                ? (s.levels || []).slice().sort((a, b) => Number(a.hierarchy_sequence) - Number(b.hierarchy_sequence))
                : [];
            let rows = [];

            if (typeSel.value === 'Initial') {
                rows = levels.map(l => {
                    const exp = Number(l.expected_count || 0);
                    const ext = Number(l.existing_count || 0);
                    const nw = Math.max(0, exp - ext);
                    return {
                        sequence: l.hierarchy_sequence,
                        name: l.name,
                        parent_name: l.parent_name || 'Warehouse (Root)',
                        children_per_parent: Number(l.children_per_parent || 0),
                        expected: exp,
                        existing: ext,
                        new_count: nw,
                    };
                });
            } else {
                const validChildLevels = getValidIncrementalChildLevels(s);
                const targetChildTypeId = childTypeSel.value || (validChildLevels[0]?.location_type_id ? String(validChildLevels[0].location_type_id) : '');
                const addCount = Math.max(0, parseInt(addCountInp.value || '0', 10) || 0);

                if (targetChildTypeId && addCount > 0) {
                    if (!generateDesc) {
                        const targetLevel = validChildLevels.find(l => String(l.location_type_id) === String(targetChildTypeId));
                        if (targetLevel) {
                            rows.push({
                                sequence: targetLevel.hierarchy_sequence,
                                name: targetLevel.name,
                                parent_name: targetLevel.parent_name || 'Warehouse (Root)',
                                children_per_parent: addCount,
                                expected: addCount,
                                existing: Number(targetLevel.existing_count || 0),
                                new_count: addCount,
                            });
                        }
                    } else {
                        const countsByType = {};
                        levels.forEach(l => {
                            const typeId = String(l.location_type_id);
                            const parentTypeId = l.parent_location_type_id ? String(l.parent_location_type_id) : '';
                            let cnt = 0;
                            let childrenPerParent = Number(l.children_per_parent || 0);

                            if (typeId === String(targetChildTypeId)) {
                                cnt = addCount;
                                childrenPerParent = addCount;
                                countsByType[typeId] = cnt;
                            } else if (parentTypeId && countsByType[parentTypeId] !== undefined) {
                                cnt = countsByType[parentTypeId] * childrenPerParent;
                                countsByType[typeId] = cnt;
                            } else {
                                return;
                            }

                            rows.push({
                                sequence: l.hierarchy_sequence,
                                name: l.name,
                                parent_name: l.parent_name || 'Warehouse (Root)',
                                children_per_parent: childrenPerParent,
                                expected: cnt,
                                existing: Number(l.existing_count || 0),
                                new_count: cnt,
                            });
                        });
                    }
                }
            }

            if (rows.length === 0) {
                const msg = (typeSel.value === 'Incremental' && scopeSel.value === 'Selected Parent Location' && !parentSel.value)
                    ? 'Select a Parent Location to preview incremental child records.'
                    : 'Enter valid incremental options to preview records.';
                previewTbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-3 small">${msg}</td></tr>`;
                previewTfoot.classList.add('d-none');
                expectedDisp.value = '0';
                existingDisp.value = formatNum(s ? (s.existing_count || 0) : 0);
                newDisp.value = '0';
                totalExpectedEl.textContent = '0';
                totalExistingEl.textContent = '0';
                totalNewEl.textContent = '0';
                return;
            }

            previewTfoot.classList.remove('d-none');
            let sumExpected = 0;
            let sumExisting = 0;
            let sumNew = 0;

            previewTbody.innerHTML = rows.map(r => {
                sumExpected += r.expected;
                sumExisting += r.existing;
                sumNew += r.new_count;
                return `<tr>
                    <td>${escapeHtml(r.sequence)}</td>
                    <td class="fw-semibold">${escapeHtml(r.name)}</td>
                    <td>${escapeHtml(r.parent_name)}</td>
                    <td class="text-end">${formatNum(r.children_per_parent)}</td>
                    <td class="text-end">${formatNum(r.expected)}</td>
                    <td class="text-end">${formatNum(r.existing)}</td>
                    <td class="text-end fw-semibold text-success">${formatNum(r.new_count)}</td>
                </tr>`;
            }).join('');

            totalExpectedEl.textContent = formatNum(sumExpected);
            totalExistingEl.textContent = formatNum(sumExisting);
            totalNewEl.textContent = formatNum(sumNew);

            expectedDisp.value = formatNum(sumExpected);
            existingDisp.value = formatNum(sumExisting);
            newDisp.value = formatNum(sumNew);
        }

        async function fetchWarehouseConfig(paramsObj, signal) {
            const qs = new URLSearchParams();
            Object.keys(paramsObj).forEach(k => {
                if (paramsObj[k] !== undefined && paramsObj[k] !== null && paramsObj[k] !== '') {
                    qs.set(k, paramsObj[k]);
                }
            });
            const url = `${baseConfigUrl}/${encodeURIComponent(whSel.value)}${qs.toString() ? ('?' + qs.toString()) : ''}`;
            const res = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal,
            });
            if (!res.ok) throw new Error('Failed to load warehouse config');
            return await res.json();
        }

        async function loadParentsForStructure(structureId, preferredParentId = '') {
            if (!whSel.value || (!structureId && isGenerateDescendantsEnabled())) {
                cachedParents = [];
                parentsTotal = 0;
                parentsHasMore = false;
                rebuildParentOptions('');
                return;
            }
            if (parentSearchController) parentSearchController.abort();
            parentSearchController = new AbortController();
            try {
                const data = await fetchWarehouseConfig({
                    structure_id: structureId || '',
                    include_all_parents: (!structureId || !isGenerateDescendantsEnabled()) ? '1' : '',
                    selected_parent_id: preferredParentId || '',
                }, parentSearchController.signal);
                cachedParents = data.parents || [];
                cachedChildCountsByType = data.child_counts_by_type || {};
                parentsTotal = Number(data.parents_total ?? cachedParents.length);
                parentsHasMore = Boolean(data.parents_has_more);
                rebuildParentOptions(preferredParentId);
            } catch (err) {
                if (err.name === 'AbortError') return;
            }
        }

        async function refreshSelectedParentChildCounts(parentId) {
            if (!whSel.value) return;
            try {
                const data = await fetchWarehouseConfig({
                    structure_id: structSel.value || '',
                    selected_parent_id: parentId || '',
                });
                cachedChildCountsByType = data.child_counts_by_type || {};
                syncStartingNumberDisplay();
            } catch (err) {
                // ignore
            }
        }

        async function loadWhConfig() {
            syncWarehouseDisplays();
            if (!whSel || !whSel.value) {
                cachedStructures = [];
                cachedParents = [];
                cachedLocationTypes = [];
                cachedChildCountsByType = {};
                parentsTotal = 0;
                parentsHasMore = false;
                selectedParentMeta = null;
                structSel.innerHTML = '<option value="">Select Structure</option>';
                syncTypeAndScopeUI(false);
                renderPreview();
                return;
            }

            if (configFetchController) configFetchController.abort();
            configFetchController = new AbortController();

            const initStruct = applyInitialValues ? (rootEl.dataset.initialStructure || '') : '';
            const initParent = applyInitialValues ? (rootEl.dataset.initialParent || '') : '';
            const initChildType = applyInitialValues ? (rootEl.dataset.initialChildType || '') : '';
            const initScope = applyInitialValues ? (rootEl.dataset.initialScope || '') : '';

            try {
                const data = await fetchWarehouseConfig({
                    structure_id: initStruct,
                    selected_parent_id: initParent,
                    include_all_parents: !isGenerateDescendantsEnabled() ? '1' : '',
                }, configFetchController.signal);

                cachedStructures = data.structures || [];
                cachedLocationTypes = data.active_location_types || [];
                cachedChildCountsByType = data.child_counts_by_type || {};
                structSel.innerHTML = '';

                if (cachedStructures.length === 0) {
                    structSel.add(new Option('No Confirmed/Active Structure found', ''));
                } else {
                    cachedStructures.forEach(s => {
                        structSel.add(new Option(`${s.code} - ${s.name}`, s.id));
                    });
                    if (initStruct && Array.from(structSel.options).some(o => String(o.value) === String(initStruct))) {
                        structSel.value = String(initStruct);
                    }
                }

                if (applyInitialValues && initScope && Array.from(scopeSel.options).some(o => o.value === initScope)) {
                    scopeSel.value = initScope;
                }

                if (String(structSel.value || '') !== String(data.selected_structure_id || '') && structSel.value) {
                    await loadParentsForStructure(structSel.value, initParent);
                } else {
                    cachedParents = data.parents || [];
                    parentsTotal = Number(data.parents_total ?? cachedParents.length);
                    parentsHasMore = Boolean(data.parents_has_more);
                    selectedParentMeta = null;
                    rebuildParentOptions(initParent);
                }

                syncTypeAndScopeUI(applyInitialValues);
                if (applyInitialValues && initParent && Array.from(parentSel.options).some(o => String(o.value) === String(initParent))) {
                    parentSel.value = String(initParent);
                }
                renderPreview(initChildType);
                applyInitialValues = false;
            } catch (err) {
                if (err.name === 'AbortError') return;
            }
        }

        // Live AJAX parent_search integration with the custom searchable select dropdown
        parentSel._sattvaRemoteSearch = async function (query) {
            if (!whSel.value) return;
            if (!structSel.value && isGenerateDescendantsEnabled()) return;
            if (parentSearchController) parentSearchController.abort();
            parentSearchController = new AbortController();
            const data = await fetchWarehouseConfig({
                structure_id: structSel.value || '',
                include_all_parents: (!structSel.value || !isGenerateDescendantsEnabled()) ? '1' : '',
                parent_search: query || '',
                selected_parent_id: !query && selectedParentMeta ? selectedParentMeta.id : '',
            }, parentSearchController.signal);
            cachedParents = data.parents || [];
            parentsTotal = Number(data.parents_total ?? cachedParents.length);
            parentsHasMore = Boolean(data.parents_has_more);
            rebuildParentOptions(selectedParentMeta ? selectedParentMeta.id : parentSel.value);
        };

        if (whSel) {
            whSel.addEventListener('change', function () {
                applyInitialValues = false;
                selectedParentMeta = null;
                loadWhConfig();
            });
        }
        if (structSel) {
            structSel.addEventListener('change', async function () {
                selectedParentMeta = null;
                parentSel.value = '';
                await loadParentsForStructure(structSel.value, '');
                renderPreview();
            });
        }
        if (typeSel) {
            typeSel.addEventListener('change', function () {
                syncTypeAndScopeUI(false);
                renderPreview();
            });
        }
        if (genDescSel) {
            genDescSel.addEventListener('change', async function () {
                syncTypeAndScopeUI(true);
                await loadParentsForStructure(structSel.value, parentSel.value);
                renderPreview();
            });
        }
        if (scopeSel) {
            scopeSel.addEventListener('change', function () {
                if (typeSel.value === 'Initial' && scopeSel.value !== 'Full Configuration') {
                    scopeSel.value = 'Full Configuration';
                }
                if (scopeSel.value === 'Full Configuration') {
                    selectedParentMeta = null;
                    parentSel.value = '';
                    refreshSelectedParentChildCounts('');
                }
                syncTypeAndScopeUI(true);
                renderPreview();
            });
        }
        if (parentSel) {
            parentSel.addEventListener('change', async function () {
                if (parentSel.value === '__WAREHOUSE_ROOT__') {
                    scopeSel.value = 'Full Configuration';
                    selectedParentMeta = null;
                    parentSel.value = '';
                    syncTypeAndScopeUI(true);
                    await refreshSelectedParentChildCounts('');
                } else if (parentSel.value !== '') {
                    const opt = parentSel.options[parentSel.selectedIndex];
                    selectedParentMeta = {
                        id: parentSel.value,
                        label: opt ? opt.text : '',
                        typeId: opt?.dataset?.typeId || '',
                    };
                    if (typeSel.value === 'Incremental' && scopeSel.value === 'Full Configuration') {
                        scopeSel.value = 'Selected Parent Location';
                        syncTypeAndScopeUI(true);
                    }
                    await refreshSelectedParentChildCounts(parentSel.value);
                } else {
                    selectedParentMeta = null;
                    await refreshSelectedParentChildCounts('');
                }
                renderPreview();
            });
        }
        if (childTypeSel) {
            childTypeSel.addEventListener('change', function () {
                syncStartingNumberDisplay();
                renderPreview();
            });
        }
        if (addCountInp) {
            addCountInp.addEventListener('input', function () {
                renderPreview();
            });
            addCountInp.addEventListener('change', function () {
                renderPreview();
            });
        }

        syncWarehouseDisplays();
        syncTypeAndScopeUI(true);
        if (whSel && whSel.value) {
            loadWhConfig();
        } else {
            renderPreview();
        }
    })();
    </script>
@endif
