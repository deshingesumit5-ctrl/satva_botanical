@php
    $isEdit = isset($structure) && $structure->exists;
    $levelsLocked = $levelsLocked ?? false;
    $canOverrideInvStorage = $canOverrideInvStorage ?? (auth()->user()?->hasPermission('masters.location_structures.override') ?? false);
    $nextVersionsByWarehouse = $nextVersionsByWarehouse ?? [];

    $rows = old('levels', $isEdit
        ? $structure->details->map(fn($d) => $d->toArray())->all()
        : [[
            'location_type_id'        => '',
            'parent_location_type_id' => '',
            'hierarchy_sequence'      => 1,
            'number_of_children'      => 1,
            'location_code_prefix'    => '',
            'numbering_format'        => 'NUMERIC_PADDED',
            'starting_number'         => 1,
            'number_of_digits'        => 2,
            'separator'               => '-',
            'allow_inventory_storage' => 1,
            'status'                  => 'Active',
        ]]
    );

    if (!$isEdit) {
        $selectedWhIds = (array) old('warehouse_ids', old('warehouse_id')
            ? [old('warehouse_id')]
            : (request()->filled('warehouse_ids')
                ? (array) request('warehouse_ids')
                : (request()->filled('warehouse_id') ? [request('warehouse_id')] : [])));
        $selectedWhIds = array_values(array_unique(array_filter(array_map('strval', $selectedWhIds))));
        $selectedWhCollection = $warehouses->whereIn('id', array_map('intval', $selectedWhIds))->values();

        if ($selectedWhCollection->isEmpty()) {
            $initialConfigId = 'Auto (LSC-<WH>-V1)';
            $initialWhCode = '-';
            $initialWhName = '-';
            $initialVersion = '-';
        } elseif ($selectedWhCollection->count() === 1) {
            $firstWh = $selectedWhCollection->first();
            $ver = (int) ($nextVersionsByWarehouse[$firstWh->id] ?? 1);
            $sanitized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $firstWh->code));
            $initialConfigId = 'LSC-' . $sanitized . '-V' . $ver;
            $initialWhCode = $firstWh->code;
            $initialWhName = $firstWh->name;
            $initialVersion = 'V' . $ver;
        } else {
            $initialWhCode = $selectedWhCollection->pluck('code')->implode(', ');
            $initialWhName = $selectedWhCollection->pluck('name')->implode(', ');
            $cfgParts = [];
            $verParts = [];
            foreach ($selectedWhCollection as $whItem) {
                $ver = (int) ($nextVersionsByWarehouse[$whItem->id] ?? 1);
                $sanitized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $whItem->code));
                $cfgParts[] = 'LSC-' . $sanitized . '-V' . $ver;
                $verParts[] = $whItem->code . ': V' . $ver;
            }
            $initialConfigId = implode(', ', $cfgParts);
            $initialVersion = implode(', ', $verParts);
        }
        $currentStatus = 'Draft';
    } else {
        $selectedWhIds = [];
        $selectedWh = $warehouses->firstWhere('id', (int) old('warehouse_id', $structure->warehouse_id)) ?: $structure->warehouse;
        $initialConfigId = $structure->configuration_code;
        $initialWhCode = $selectedWh?->code ?? '-';
        $initialWhName = $selectedWh?->name ?? '-';
        $initialVersion = 'V' . $structure->version_number;
        $currentStatus = $structure->status ?? 'Draft';
    }

    $statusBadgeCls = match ($currentStatus) {
        'Active'    => 'bg-success-subtle text-success-emphasis',
        'Confirmed' => 'bg-info-subtle text-info-emphasis',
        'Draft'     => 'bg-warning-subtle text-warning-emphasis',
        default     => 'bg-secondary-subtle text-secondary-emphasis',
    };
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

@if($levelsLocked)
    <div class="alert alert-info mb-3 small">
        <i class="bi bi-info-circle me-1"></i>
        Locations or generation logs already exist for this structure. Hierarchy levels are locked; you can update Configuration Name, Effective From, and Remarks (or use <strong>Create New Version</strong> from View).
    </div>
@endif

@if($warehouses->isEmpty())
    <div class="alert alert-warning mb-3 small">
        No Active Warehouses currently have <strong>Detailed Location Tracking = Yes</strong>. Enable Detailed Location Tracking in Warehouse Master first.
    </div>
@endif

<div id="structureFormRoot"
    data-is-edit="{{ $isEdit ? '1' : '0' }}"
    data-can-override-inv="{{ $canOverrideInvStorage ? '1' : '0' }}"
    data-warehouse-info-url-template="{{ route('masters.location-structures.warehouse-info', ['warehouse' => '__WH_ID__']) }}">

    {{-- Section 5 Auto-Display Header Metadata --}}
    <div class="row g-2 mb-3 p-2 rounded-3 border bg-light-subtle">
        <div class="col-md-3 col-sm-6">
            <label class="form-label small mb-1">Configuration ID</label>
            <input type="text" id="lsDisplayConfigId" class="form-control form-control-sm bg-light fw-semibold text-truncate"
                value="{{ $initialConfigId }}" title="{{ $initialConfigId }}" readonly>
        </div>
        <div class="col-md-2 col-sm-6">
            <label class="form-label small mb-1">Warehouse Code</label>
            <input type="text" id="lsDisplayWhCode" class="form-control form-control-sm bg-light text-truncate"
                value="{{ $initialWhCode }}" title="{{ $initialWhCode }}" readonly>
        </div>
        <div class="col-md-3 col-sm-6">
            <label class="form-label small mb-1">Warehouse Name</label>
            <input type="text" id="lsDisplayWhName" class="form-control form-control-sm bg-light text-truncate"
                value="{{ $initialWhName }}" title="{{ $initialWhName }}" readonly>
        </div>
        <div class="col-md-2 col-sm-3">
            <label class="form-label small mb-1">Configuration Version</label>
            <input type="text" id="lsDisplayVersion" class="form-control form-control-sm bg-light fw-semibold text-truncate"
                value="{{ $initialVersion }}" title="{{ $initialVersion }}" readonly>
        </div>
        <div class="col-md-2 col-sm-3">
            <label class="form-label small mb-1">Configuration Status</label>
            <div class="form-control form-control-sm bg-light d-flex align-items-center" id="lsDisplayStatusWrap" readonly>
                <span class="badge {{ $statusBadgeCls }}" id="lsDisplayStatusBadge">{{ $currentStatus }}</span>
            </div>
        </div>
    </div>

    {{-- Editable Header Fields --}}
    <div class="row g-3 mb-3">
        <div class="col-md-5">
            @if(!$isEdit)
                <label class="form-label required">Warehouses</label>
                <x-multi-warehouse-picker
                    name="warehouse_ids"
                    id="structureWarehousesPicker"
                    :warehouses="$warehouses"
                    :selected="$selectedWhIds"
                    placeholder="Select Warehouses (Detailed Tracking Enabled)"
                    :required="true"
                />
            @else
                <label class="form-label required">Warehouse</label>
                @if($levelsLocked)
                    <input type="hidden" name="warehouse_id" value="{{ $structure->warehouse_id }}">
                @endif
                <select name="{{ $levelsLocked ? '_warehouse_id_display' : 'warehouse_id' }}" id="structureWarehouseSelect" class="form-select" {{ $levelsLocked ? 'disabled' : 'required' }}>
                    <option value="">Select Warehouse (Detailed Tracking Enabled)</option>
                    @if($levelsLocked && $structure->warehouse && !$warehouses->contains('id', $structure->warehouse_id))
                        <option value="{{ $structure->warehouse->id }}"
                            data-code="{{ $structure->warehouse->code }}"
                            data-name="{{ $structure->warehouse->name }}"
                            selected>
                            {{ $structure->warehouse->code }} - {{ $structure->warehouse->name }}
                        </option>
                    @endif
                    @foreach($warehouses as $wh)
                        <option value="{{ $wh->id }}"
                            data-code="{{ $wh->code }}"
                            data-name="{{ $wh->name }}"
                            {{ (string) old('warehouse_id', $structure->warehouse_id ?? '') === (string) $wh->id ? 'selected' : '' }}>
                            {{ $wh->code }} - {{ $wh->name }}
                        </option>
                    @endforeach
                </select>
            @endif
        </div>
        <div class="col-md-5">
            <label class="form-label required">Configuration Name</label>
            <input type="text" name="configuration_name" class="form-control"
                value="{{ old('configuration_name', $structure->configuration_name ?? '') }}"
                placeholder="e.g. Raw Material Warehouse Storage Structure" required>
        </div>
        <div class="col-md-2">
            <label class="form-label">Effective From</label>
            <input type="date" name="effective_from" class="form-control"
                value="{{ old('effective_from', optional($structure->effective_from)->format('Y-m-d') ?? now()->toDateString()) }}">
        </div>
    </div>

    {{-- Section 6 Detail Grid --}}
    <div class="card border mb-3">
        <div class="card-header bg-light d-flex justify-content-between align-items-center py-2">
            <span class="fw-bold small">Storage Hierarchy Configuration Levels</span>
            @if(!$levelsLocked)
                <button type="button" class="btn btn-sm btn-primary-sattva" id="addStructureLevelBtn">
                    <i class="bi bi-plus-lg me-1"></i> Add Level
                </button>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table table-borderless align-middle mb-0">
                <tbody id="structureLevelsBody">
                    @foreach($rows as $i => $row)
                        @php
                            $rowStatus = ($row['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
                            $isRowInactive = $rowStatus === 'Inactive';
                            $selLt = !empty($row['location_type_id']) ? $locationTypes->firstWhere('id', (int) $row['location_type_id']) : null;
                            $masterDisallowsInv = $selLt && !$selLt->allow_inventory_storage;
                            $invLockedByMaster = $masterDisallowsInv && !$canOverrideInvStorage;
                            $rawAllowInv = $row['allow_inventory_storage'] ?? ($selLt ? ($selLt->allow_inventory_storage ? '1' : '0') : '1');
                            $invVal = $invLockedByMaster ? '0' : (filter_var($rawAllowInv, FILTER_VALIDATE_BOOLEAN) ? '1' : '0');
                        @endphp
                        <tr class="structure-level-row {{ $isRowInactive ? 'bg-light opacity-75' : '' }}">
                            <td class="p-3 border-bottom">
                                <div class="row g-2 align-items-end mb-2">
                                    <div class="col-md-1 col-4">
                                        <label class="form-label small mb-1">Seq</label>
                                        <input type="number" name="levels[{{ $i }}][hierarchy_sequence]" class="form-control form-control-sm ls-seq" value="{{ $row['hierarchy_sequence'] ?? ($i + 1) }}" readonly>
                                    </div>
                                    <div class="col-md-3 col-8">
                                        <label class="form-label small required mb-1">Location Type</label>
                                        <select name="levels[{{ $i }}][location_type_id]" class="form-select form-select-sm ls-type" {{ $levelsLocked ? 'disabled' : ($isRowInactive ? '' : 'required') }} data-was-required="1">
                                            <option value="">Select Type</option>
                                            @foreach($locationTypes as $lt)
                                                <option value="{{ $lt->id }}"
                                                    data-type-name="{{ $lt->name }}"
                                                    data-type-code="{{ $lt->code }}"
                                                    data-prefix="{{ $lt->default_numbering_prefix }}"
                                                    data-digits="{{ $lt->default_digits }}"
                                                    data-format="{{ $lt->default_numbering_format }}"
                                                    data-separator="{{ $lt->default_separator }}"
                                                    data-allow-inv="{{ $lt->allow_inventory_storage ? '1' : '0' }}"
                                                    data-can-have-children="{{ $lt->can_have_children ? '1' : '0' }}"
                                                    data-allow-multi="{{ $lt->allow_multiple_children ? '1' : '0' }}"
                                                    {{ (string) ($row['location_type_id'] ?? '') === (string) $lt->id ? 'selected' : '' }}>
                                                    {{ $lt->name }} ({{ $lt->code }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-3 col-8">
                                        <label class="form-label small mb-1">Parent Level</label>
                                        <select name="levels[{{ $i }}][parent_location_type_id]" class="form-select form-select-sm ls-parent" {{ $levelsLocked ? 'disabled' : '' }}>
                                            <option value="">Warehouse (Root)</option>
                                            @foreach($locationTypes->where('can_have_children', true) as $plt)
                                                <option value="{{ $plt->id }}" {{ (string) ($row['parent_location_type_id'] ?? '') === (string) $plt->id ? 'selected' : '' }}>
                                                    {{ $plt->name }} ({{ $plt->code }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-2 col-4">
                                        <label class="form-label small required mb-1">Children / Parent</label>
                                        <input type="number" min="1" name="levels[{{ $i }}][number_of_children]" class="form-control form-control-sm ls-children" value="{{ $row['number_of_children'] ?? 1 }}" {{ $levelsLocked ? 'disabled' : ($isRowInactive ? '' : 'required') }} data-was-required="1">
                                    </div>
                                    <div class="col-md-2 col-6">
                                        <label class="form-label small required mb-1">Status</label>
                                        <select name="levels[{{ $i }}][status]" class="form-select form-select-sm ls-status" data-keep-select="1" {{ $levelsLocked ? 'disabled' : '' }}>
                                            <option value="Active" {{ $rowStatus === 'Active' ? 'selected' : '' }}>Active</option>
                                            <option value="Inactive" {{ $rowStatus === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                                        </select>
                                    </div>
                                    <div class="col-md-1 col-2 text-end">
                                        @if(!$levelsLocked)
                                            <button type="button" class="btn btn-sm btn-icon btn-outline-danger ls-remove-row" title="Remove Level">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                                <div class="row g-2 align-items-end pt-2 border-top border-light-subtle">
                                    <div class="col-md-2 col-6">
                                        <label class="form-label small required mb-1">Prefix</label>
                                        <input type="text" maxlength="20" name="levels[{{ $i }}][location_code_prefix]" class="form-control form-control-sm ls-prefix" value="{{ $row['location_code_prefix'] ?? '' }}" placeholder="e.g. R" {{ $levelsLocked ? 'disabled' : ($isRowInactive ? '' : 'required') }} data-was-required="1">
                                    </div>
                                    <div class="col-md-3 col-6">
                                        <label class="form-label small mb-1">Format</label>
                                        <select name="levels[{{ $i }}][numbering_format]" class="form-select form-select-sm ls-format" {{ $levelsLocked ? 'disabled' : '' }}>
                                            @foreach(\App\Models\LocationType::NUMBERING_FORMATS as $fk => $fl)
                                                <option value="{{ $fk }}" {{ ($row['numbering_format'] ?? 'NUMERIC_PADDED') === $fk ? 'selected' : '' }}>{{ $fl }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-1 col-4">
                                        <label class="form-label small required mb-1">Start</label>
                                        <input type="number" min="1" name="levels[{{ $i }}][starting_number]" class="form-control form-control-sm ls-start" value="{{ $row['starting_number'] ?? 1 }}" {{ $levelsLocked ? 'disabled' : ($isRowInactive ? '' : 'required') }} data-was-required="1">
                                    </div>
                                    <div class="col-md-1 col-4">
                                        <label class="form-label small required mb-1">Digits</label>
                                        <input type="number" min="1" max="6" name="levels[{{ $i }}][number_of_digits]" class="form-control form-control-sm ls-digits" value="{{ $row['number_of_digits'] ?? 2 }}" {{ $levelsLocked ? 'disabled' : ($isRowInactive ? '' : 'required') }} data-was-required="1">
                                    </div>
                                    <div class="col-md-1 col-4">
                                        <label class="form-label small mb-1">Sep</label>
                                        <input type="text" maxlength="5" name="levels[{{ $i }}][separator]" class="form-control form-control-sm ls-sep" value="{{ $row['separator'] ?? '-' }}" {{ $levelsLocked ? 'disabled' : '' }}>
                                    </div>
                                    <div class="col-md-2 col-6">
                                        <label class="form-label small required mb-1">Inv Storage</label>
                                        <input type="hidden" name="levels[{{ $i }}][allow_inventory_storage]" class="ls-inv-storage-fallback" value="{{ $invVal }}" {{ ($levelsLocked || !$invLockedByMaster) ? 'disabled' : '' }}>
                                        <select name="levels[{{ $i }}][allow_inventory_storage]" class="form-select form-select-sm ls-inv-storage" {{ ($levelsLocked || $invLockedByMaster) ? 'disabled' : '' }}>
                                            <option value="1" {{ $invVal === '1' ? 'selected' : '' }}>Yes</option>
                                            <option value="0" {{ $invVal === '0' ? 'selected' : '' }}>No</option>
                                        </select>
                                        <div class="text-muted ls-inv-lock-note {{ $invLockedByMaster ? '' : 'd-none' }}" style="font-size: 0.68rem;">
                                            <i class="bi bi-lock-fill me-1"></i>Locked by Location Type
                                        </div>
                                    </div>
                                    <div class="col-md-2 col-6">
                                        <label class="form-label small mb-1">Expected / Sample</label>
                                        <div class="d-flex align-items-center gap-2 small">
                                            <span class="badge {{ $isRowInactive ? 'bg-secondary-subtle text-secondary-emphasis' : 'bg-success-subtle text-success-emphasis' }} ls-expected-badge">{{ $isRowInactive ? '0' : number_format((int) ($row['expected_count'] ?? 0)) }}</span>
                                            <div class="text-muted ls-sample-code text-truncate" style="font-size: 0.72rem;">{{ $isRowInactive ? 'Inactive' : '-' }}</div>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2 flex-wrap gap-2">
            <div class="small">
                <strong>Expected Total Generated Locations:</strong>
                <span class="badge bg-success fs-6 ms-1" id="structureTotalExpected">{{ number_format((int) ($structure->expected_location_count ?? 0)) }}</span>
            </div>
            <div class="small text-warning fw-semibold d-none" id="structureLargeScaleWarning">
                <i class="bi bi-exclamation-triangle me-1"></i> Large hierarchy (>10,000 locations): chunked batch generation recommended.
            </div>
        </div>
    </div>

    {{-- Section 10 Collapsible Hierarchy Tree Preview --}}
    <div class="card border mb-3" id="structureTreePreviewCard">
        <div class="card-header bg-light d-flex justify-content-between align-items-center py-2 flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 ls-tree-panel-toggle" data-target="#lsTreePreviewCollapse" aria-expanded="true" title="Toggle Hierarchy Tree Preview">
                    <i class="bi bi-chevron-down"></i>
                </button>
                <span class="fw-bold small">Hierarchy Tree Preview</span>
                <span class="badge bg-success-subtle text-success-emphasis" id="lsTreeValidationBadge">Valid Hierarchy</span>
            </div>
            <div class="d-flex align-items-center gap-2 small flex-wrap">
                <span class="text-muted">Active Levels: <strong id="lsTreeActiveLevels">{{ (int) ($structure->total_levels ?? 0) }}</strong></span>
                <span class="text-muted">| Expected: <strong class="text-success" id="lsTreeExpectedTotal">{{ number_format((int) ($structure->expected_location_count ?? 0)) }}</strong></span>
                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 ls-tree-expand-all" data-tree-container="#lsFormTreeBody">Expand All</button>
                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 ls-tree-collapse-all" data-tree-container="#lsFormTreeBody">Collapse All</button>
            </div>
        </div>
        <div id="lsTreePreviewCollapse" class="card-body p-3 bg-white">
            <div id="lsTreeValidationIssues" class="alert alert-warning py-2 px-3 small mb-2 d-none"></div>
            <div id="lsFormTreeBody" class="small">
                <div class="text-muted">Configure active hierarchy levels above to preview the dynamic warehouse storage tree.</div>
            </div>
        </div>
    </div>

    <template id="structureLevelRowTemplate">
        <tr class="structure-level-row">
            <td class="p-3 border-bottom">
                <div class="row g-2 align-items-end mb-2">
                    <div class="col-md-1 col-4">
                        <label class="form-label small mb-1">Seq</label>
                        <input type="number" name="levels[__IDX__][hierarchy_sequence]" class="form-control form-control-sm ls-seq" value="1" readonly>
                    </div>
                    <div class="col-md-3 col-8">
                        <label class="form-label small required mb-1">Location Type</label>
                        <select name="levels[__IDX__][location_type_id]" class="form-select form-select-sm ls-type" required data-was-required="1">
                            <option value="">Select Type</option>
                            @foreach($locationTypes as $lt)
                                <option value="{{ $lt->id }}"
                                    data-type-name="{{ $lt->name }}"
                                    data-type-code="{{ $lt->code }}"
                                    data-prefix="{{ $lt->default_numbering_prefix }}"
                                    data-digits="{{ $lt->default_digits }}"
                                    data-format="{{ $lt->default_numbering_format }}"
                                    data-separator="{{ $lt->default_separator }}"
                                    data-allow-inv="{{ $lt->allow_inventory_storage ? '1' : '0' }}"
                                    data-can-have-children="{{ $lt->can_have_children ? '1' : '0' }}"
                                    data-allow-multi="{{ $lt->allow_multiple_children ? '1' : '0' }}">
                                    {{ $lt->name }} ({{ $lt->code }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 col-8">
                        <label class="form-label small mb-1">Parent Level</label>
                        <select name="levels[__IDX__][parent_location_type_id]" class="form-select form-select-sm ls-parent">
                            <option value="">Warehouse (Root)</option>
                            @foreach($locationTypes->where('can_have_children', true) as $plt)
                                <option value="{{ $plt->id }}">{{ $plt->name }} ({{ $plt->code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 col-4">
                        <label class="form-label small required mb-1">Children / Parent</label>
                        <input type="number" min="1" name="levels[__IDX__][number_of_children]" class="form-control form-control-sm ls-children" value="1" required data-was-required="1">
                    </div>
                    <div class="col-md-2 col-6">
                        <label class="form-label small required mb-1">Status</label>
                        <select name="levels[__IDX__][status]" class="form-select form-select-sm ls-status" data-keep-select="1">
                            <option value="Active" selected>Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-1 col-2 text-end">
                        <button type="button" class="btn btn-sm btn-icon btn-outline-danger ls-remove-row" title="Remove Level"><i class="bi bi-x-lg"></i></button>
                    </div>
                </div>
                <div class="row g-2 align-items-end pt-2 border-top border-light-subtle">
                    <div class="col-md-2 col-6">
                        <label class="form-label small required mb-1">Prefix</label>
                        <input type="text" maxlength="20" name="levels[__IDX__][location_code_prefix]" class="form-control form-control-sm ls-prefix" placeholder="Prefix" required data-was-required="1">
                    </div>
                    <div class="col-md-3 col-6">
                        <label class="form-label small mb-1">Format</label>
                        <select name="levels[__IDX__][numbering_format]" class="form-select form-select-sm ls-format">
                            @foreach(\App\Models\LocationType::NUMBERING_FORMATS as $fk => $fl)
                                <option value="{{ $fk }}">{{ $fl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-1 col-4">
                        <label class="form-label small required mb-1">Start</label>
                        <input type="number" min="1" name="levels[__IDX__][starting_number]" class="form-control form-control-sm ls-start" value="1" required data-was-required="1">
                    </div>
                    <div class="col-md-1 col-4">
                        <label class="form-label small required mb-1">Digits</label>
                        <input type="number" min="1" max="6" name="levels[__IDX__][number_of_digits]" class="form-control form-control-sm ls-digits" value="2" required data-was-required="1">
                    </div>
                    <div class="col-md-1 col-4">
                        <label class="form-label small mb-1">Sep</label>
                        <input type="text" maxlength="5" name="levels[__IDX__][separator]" class="form-control form-control-sm ls-sep" value="-">
                    </div>
                    <div class="col-md-2 col-6">
                        <label class="form-label small required mb-1">Inv Storage</label>
                        <input type="hidden" name="levels[__IDX__][allow_inventory_storage]" class="ls-inv-storage-fallback" value="0" disabled>
                        <select name="levels[__IDX__][allow_inventory_storage]" class="form-select form-select-sm ls-inv-storage">
                            <option value="1">Yes</option>
                            <option value="0">No</option>
                        </select>
                        <div class="text-muted ls-inv-lock-note d-none" style="font-size: 0.68rem;">
                            <i class="bi bi-lock-fill me-1"></i>Locked by Location Type
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <label class="form-label small mb-1">Expected / Sample</label>
                        <div class="d-flex align-items-center gap-2 small">
                            <span class="badge bg-success-subtle text-success-emphasis ls-expected-badge">0</span>
                            <div class="text-muted ls-sample-code text-truncate" style="font-size: 0.72rem;">-</div>
                        </div>
                    </div>
                </div>
            </td>
        </tr>
    </template>

    <div class="mb-2">
        <label class="form-label">Remarks</label>
        <textarea name="remarks" rows="2" class="form-control" placeholder="Notes about this warehouse structure">{{ old('remarks', $structure->remarks ?? '') }}</textarea>
    </div>
</div>
