@php
    $isEdit = isset($structure) && $structure->exists;
    $levelsLocked = $levelsLocked ?? false;
    $rows = old('levels', $isEdit
        ? $structure->details->map(fn($d) => $d->toArray())->all()
        : [['location_type_id' => '', 'parent_location_type_id' => '', 'hierarchy_sequence' => 1, 'number_of_children' => 1, 'location_code_prefix' => '', 'numbering_format' => 'NUMERIC_PADDED', 'starting_number' => 1, 'number_of_digits' => 2, 'separator' => '-', 'allow_inventory_storage' => 1]]
    );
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

<div class="row g-3 mb-3">
    <div class="col-md-5">
        <label class="form-label required">Warehouse</label>
        @if($levelsLocked)
            <input type="hidden" name="warehouse_id" value="{{ $structure->warehouse_id }}">
        @endif
        <select name="{{ $levelsLocked ? '_warehouse_id_display' : 'warehouse_id' }}" id="structureWarehouseSelect" class="form-select" {{ $levelsLocked ? 'disabled' : 'required' }}>
            <option value="">Select Warehouse (Detailed Tracking Enabled)</option>
            @if($levelsLocked && $structure->warehouse && !$warehouses->contains('id', $structure->warehouse_id))
                <option value="{{ $structure->warehouse->id }}" data-code="{{ $structure->warehouse->code }}" selected>
                    {{ $structure->warehouse->code }} - {{ $structure->warehouse->name }}
                </option>
            @endif
            @foreach($warehouses as $wh)
                <option value="{{ $wh->id }}" data-code="{{ $wh->code }}"
                    {{ (string) old('warehouse_id', $structure->warehouse_id ?? '') === (string) $wh->id ? 'selected' : '' }}>
                    {{ $wh->code }} - {{ $wh->name }}
                </option>
            @endforeach
        </select>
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
                    <tr class="structure-level-row">
                        <td class="p-3 border-bottom">
                            <div class="row g-2 align-items-end mb-2">
                                <div class="col-md-1 col-4">
                                    <label class="form-label small mb-1">Seq</label>
                                    <input type="number" name="levels[{{ $i }}][hierarchy_sequence]" class="form-control form-control-sm ls-seq" value="{{ $row['hierarchy_sequence'] ?? ($i + 1) }}" readonly>
                                </div>
                                <div class="col-md-4 col-8">
                                    <label class="form-label small required mb-1">Location Type</label>
                                    <select name="levels[{{ $i }}][location_type_id]" class="form-select form-select-sm ls-type" {{ $levelsLocked ? 'disabled' : 'required' }}>
                                        <option value="">Select Type</option>
                                        @foreach($locationTypes as $lt)
                                            <option value="{{ $lt->id }}"
                                                data-prefix="{{ $lt->default_numbering_prefix }}"
                                                data-digits="{{ $lt->default_digits }}"
                                                data-format="{{ $lt->default_numbering_format }}"
                                                data-separator="{{ $lt->default_separator }}"
                                                data-allow-inv="{{ $lt->allow_inventory_storage ? '1' : '0' }}"
                                                {{ (string) ($row['location_type_id'] ?? '') === (string) $lt->id ? 'selected' : '' }}>
                                                {{ $lt->name }} ({{ $lt->code }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4 col-8">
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
                                <div class="col-md-2 col-3">
                                    <label class="form-label small required mb-1">Children / Parent</label>
                                    <input type="number" min="1" name="levels[{{ $i }}][number_of_children]" class="form-control form-control-sm ls-children" value="{{ $row['number_of_children'] ?? 1 }}" {{ $levelsLocked ? 'disabled' : 'required' }}>
                                </div>
                                <div class="col-md-1 col-1 text-end">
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
                                    <input type="text" maxlength="20" name="levels[{{ $i }}][location_code_prefix]" class="form-control form-control-sm ls-prefix" value="{{ $row['location_code_prefix'] ?? '' }}" placeholder="e.g. R" {{ $levelsLocked ? 'disabled' : 'required' }}>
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
                                    <label class="form-label small mb-1">Start</label>
                                    <input type="number" min="1" name="levels[{{ $i }}][starting_number]" class="form-control form-control-sm ls-start" value="{{ $row['starting_number'] ?? 1 }}" {{ $levelsLocked ? 'disabled' : 'required' }}>
                                </div>
                                <div class="col-md-1 col-4">
                                    <label class="form-label small mb-1">Digits</label>
                                    <input type="number" min="1" max="6" name="levels[{{ $i }}][number_of_digits]" class="form-control form-control-sm ls-digits" value="{{ $row['number_of_digits'] ?? 2 }}" {{ $levelsLocked ? 'disabled' : 'required' }}>
                                </div>
                                <div class="col-md-1 col-4">
                                    <label class="form-label small mb-1">Sep</label>
                                    <input type="text" maxlength="5" name="levels[{{ $i }}][separator]" class="form-control form-control-sm ls-sep" value="{{ $row['separator'] ?? '-' }}" {{ $levelsLocked ? 'disabled' : '' }}>
                                </div>
                                <div class="col-md-2 col-6">
                                    <label class="form-label small mb-1">Inv Storage</label>
                                    <select name="levels[{{ $i }}][allow_inventory_storage]" class="form-select form-select-sm ls-inv-storage" {{ $levelsLocked ? 'disabled' : '' }}>
                                        <option value="1" {{ (string) ($row['allow_inventory_storage'] ?? '1') === '1' ? 'selected' : '' }}>Yes</option>
                                        <option value="0" {{ (string) ($row['allow_inventory_storage'] ?? '1') === '0' ? 'selected' : '' }}>No</option>
                                    </select>
                                </div>
                                <div class="col-md-2 col-6">
                                    <label class="form-label small mb-1">Expected / Sample</label>
                                    <div class="d-flex align-items-center gap-2 small">
                                        <span class="badge bg-success-subtle text-success-emphasis ls-expected-badge">{{ number_format((int) ($row['expected_count'] ?? 0)) }}</span>
                                        <div class="text-muted ls-sample-code text-truncate" style="font-size: 0.72rem;">-</div>
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
        <div class="small">
            <strong>Expected Total Generated Locations:</strong>
            <span class="badge bg-success fs-6 ms-1" id="structureTotalExpected">{{ number_format((int) ($structure->expected_location_count ?? 0)) }}</span>
        </div>
        <div class="small text-warning fw-semibold d-none" id="structureLargeScaleWarning">
            <i class="bi bi-exclamation-triangle me-1"></i> Large hierarchy (>10,000 locations): chunked batch generation recommended.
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
                <div class="col-md-4 col-8">
                    <label class="form-label small required mb-1">Location Type</label>
                    <select name="levels[__IDX__][location_type_id]" class="form-select form-select-sm ls-type" required>
                        <option value="">Select Type</option>
                        @foreach($locationTypes as $lt)
                            <option value="{{ $lt->id }}"
                                data-prefix="{{ $lt->default_numbering_prefix }}"
                                data-digits="{{ $lt->default_digits }}"
                                data-format="{{ $lt->default_numbering_format }}"
                                data-separator="{{ $lt->default_separator }}"
                                data-allow-inv="{{ $lt->allow_inventory_storage ? '1' : '0' }}">
                                {{ $lt->name }} ({{ $lt->code }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 col-8">
                    <label class="form-label small mb-1">Parent Level</label>
                    <select name="levels[__IDX__][parent_location_type_id]" class="form-select form-select-sm ls-parent">
                        <option value="">Warehouse (Root)</option>
                        @foreach($locationTypes->where('can_have_children', true) as $plt)
                            <option value="{{ $plt->id }}">{{ $plt->name }} ({{ $plt->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 col-3">
                    <label class="form-label small required mb-1">Children / Parent</label>
                    <input type="number" min="1" name="levels[__IDX__][number_of_children]" class="form-control form-control-sm ls-children" value="1" required>
                </div>
                <div class="col-md-1 col-1 text-end">
                    <button type="button" class="btn btn-sm btn-icon btn-outline-danger ls-remove-row" title="Remove Level"><i class="bi bi-x-lg"></i></button>
                </div>
            </div>
            <div class="row g-2 align-items-end pt-2 border-top border-light-subtle">
                <div class="col-md-2 col-6">
                    <label class="form-label small required mb-1">Prefix</label>
                    <input type="text" maxlength="20" name="levels[__IDX__][location_code_prefix]" class="form-control form-control-sm ls-prefix" placeholder="Prefix" required>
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
                    <label class="form-label small mb-1">Start</label>
                    <input type="number" min="1" name="levels[__IDX__][starting_number]" class="form-control form-control-sm ls-start" value="1" required>
                </div>
                <div class="col-md-1 col-4">
                    <label class="form-label small mb-1">Digits</label>
                    <input type="number" min="1" max="6" name="levels[__IDX__][number_of_digits]" class="form-control form-control-sm ls-digits" value="2" required>
                </div>
                <div class="col-md-1 col-4">
                    <label class="form-label small mb-1">Sep</label>
                    <input type="text" maxlength="5" name="levels[__IDX__][separator]" class="form-control form-control-sm ls-sep" value="-">
                </div>
                <div class="col-md-2 col-6">
                    <label class="form-label small mb-1">Inv Storage</label>
                    <select name="levels[__IDX__][allow_inventory_storage]" class="form-select form-select-sm ls-inv-storage">
                        <option value="1">Yes</option>
                        <option value="0">No</option>
                    </select>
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
