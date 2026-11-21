@extends('layouts.app')
@section('title', 'Recipe Builder - Step 2: Stage Flow')
@section('content')
@php
    $stagesPayload = $stages->map(function ($st) {
        return [
            'id' => $st->id,
            'name' => $st->stage_name ?? $st->name,
            'qc_available' => (bool) $st->qc_available,
            'allow_multiple_entry' => (bool) ($st->allow_multiple_entry ?? true),
            'parameters' => $st->parameters->map(function ($p) {
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'uom' => $p->uom,
                ];
            })->values()->all(),
        ];
    })->keyBy('id');
@endphp
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="page-title">Recipe Specification Builder</h2>
            <p class="page-subtitle">Recipe: <strong>{{ $recipe->name }}</strong> ({{ $recipe->recipe_code }}) | Step 2: Stage Flow</p>
        </div>
        <a href="{{ route('recipe.recipes.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Exit Builder</a>
    </div>

    {!! \App\Services\RecipeBuilderNav::render($step, $recipe->id) !!}

    <form action="{{ route('recipe.builder.save-step', ['recipe' => $recipe->id, 'step' => 2]) }}" method="POST" id="stageFlowForm">
        @csrf
        <div class="row g-4 mb-4">
            <!-- Left Card: Available Stages -->
            <div class="col-lg-5 col-12">
                <div class="card card-sattva h-100">
                    <div class="card-header bg-white py-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="mb-0 fw-bold text-dark">Available Stages</h6>
                            <span class="badge bg-light text-secondary border">{{ $stages->count() }} Active</span>
                        </div>
                        <input type="text" id="availableStagesSearch" class="form-control form-control-sm" placeholder="Search stages...">
                    </div>
                    <div class="card-sattva-body p-0" style="max-height: 540px; overflow-y: auto;">
                        <div class="list-group list-group-flush" id="availableStagesList">
                            @forelse($stages as $st)
                                @php
                                    $paramCount = (int) ($st->parameters_count ?? $st->parameters->count());
                                    $allowMulti = (bool) ($st->allow_multiple_entry ?? true);
                                    $alreadyInFlow = $recipeStages->contains('stage_id', $st->id);
                                    $isBlocked = !$allowMulti && $alreadyInFlow;
                                @endphp
                                <div class="list-group-item d-flex align-items-center justify-content-between gap-2 px-3 py-2 available-stage-item"
                                    data-stage-id="{{ $st->id }}"
                                    data-allow-multi="{{ $allowMulti ? '1' : '0' }}"
                                    data-search="{{ strtolower(($st->stage_name ?? '') . ' ' . ($st->stage_code ?? '') . ' ' . ($st->category ?? '')) }}">
                                    <div class="text-truncate">
                                        <div class="fw-semibold text-dark text-truncate">{{ $st->stage_name }}</div>
                                        <div class="small text-muted">{{ $paramCount }} parameter{{ $paramCount === 1 ? '' : 's' }}</div>
                                    </div>
                                    @if(!$isReadOnly)
                                        <button type="button"
                                            class="btn btn-sm {{ $isBlocked ? 'btn-outline-secondary disabled' : 'btn-outline-success' }} d-inline-flex align-items-center justify-content-center flex-shrink-0 add-stage-btn"
                                            style="min-width: 32px; height: 32px; padding: {{ $isBlocked ? '0 10px' : '0' }};"
                                            data-stage-id="{{ $st->id }}"
                                            onclick="addStageToFlow({{ $st->id }})"
                                            {{ $isBlocked ? 'disabled' : '' }}>
                                            @if($isBlocked)
                                                Added
                                            @else
                                                <i class="bi bi-plus-lg"></i>
                                            @endif
                                        </button>
                                    @endif
                                </div>
                            @empty
                                <div class="p-4 text-center text-muted small">No active stages available.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Card: Recipe Flow -->
            <div class="col-lg-7 col-12">
                <div class="card card-sattva h-100">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-0 fw-bold text-dark">Recipe Flow</h6>
                            <small class="text-muted">Drag handle <i class="bi bi-grip-vertical"></i> to reorder. Expand chevron for Completion Requirements.</small>
                        </div>
                        <span id="stageFlowSyncStatus" class="small text-muted"></span>
                    </div>
                    <div class="card-sattva-body p-3">
                        <div id="stagesContainer" class="list-group">
                            @forelse($recipeStages as $idx => $rs)
                                @php
                                    $acceptIds = is_array($rs->acceptance_parameter_ids) ? $rs->acceptance_parameter_ids : [];
                                    $procConds = is_array($rs->expected_process_conditions) ? $rs->expected_process_conditions : [];
                                    $mappedParams = $rs->parameters->count() > 0
                                        ? $rs->parameters->map(fn($rp) => $rp->parameter)->filter()->unique('id')->values()
                                        : (($rs->stage && $rs->stage->parameters->count() > 0)
                                            ? $rs->stage->parameters
                                            : ($parameters ?? collect()));
                                    $panelId = 'completionPanel_' . $idx;
                                @endphp
                                <div class="list-group-item p-3 stage-row border rounded-3 mb-3 bg-white" data-id="{{ $rs->stage_id }}" data-idx="{{ $idx }}">
                                    <input type="hidden" name="recipe_stage_ids[{{ $idx }}]" class="recipe-stage-id-input" value="{{ $rs->id }}">
                                    <input type="hidden" name="stages[{{ $idx }}]" value="{{ $rs->stage_id }}">
                                    <input type="hidden" name="qc_required_present[{{ $idx }}]" value="1">

                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                        <div class="d-flex align-items-center gap-2">
                                            @if(!$isReadOnly)
                                                <i class="bi bi-grip-vertical fs-5 text-muted drag-handle" style="cursor: grab;"></i>
                                            @endif
                                            <span class="badge bg-success rounded-2 sequence-badge d-inline-flex align-items-center justify-content-center"
                                                style="min-width: 28px; height: 28px; font-size: 0.85rem;">{{ $rs->sequence_no }}</span>
                                            <div>
                                                <div class="fw-bold text-dark stage-title">{{ $rs->stage->stage_name ?? $rs->stage->name ?? 'Stage' }}</div>
                                                <small class="text-muted">Added</small>
                                            </div>
                                        </div>

                                        <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                                            <input type="text" name="instructions[{{ $idx }}]" class="form-control form-control-sm"
                                                placeholder="Stage instructions..." value="{{ $rs->instructions }}"
                                                style="width: 190px;" {{ $isReadOnly ? 'disabled' : '' }}>
                                            <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center"
                                                style="width: 32px; height: 32px;"
                                                data-bs-toggle="collapse" data-bs-target="#{{ $panelId }}" aria-expanded="false" title="Completion Requirements">
                                                <i class="bi bi-chevron-down"></i>
                                            </button>
                                            @if(!$isReadOnly)
                                                <button type="button" class="btn btn-sm btn-outline-danger d-inline-flex align-items-center justify-content-center"
                                                    style="width: 32px; height: 32px;"
                                                    onclick="confirmRemoveStage(this)" title="Remove stage">
                                                    <i class="bi bi-x-lg"></i>
                                                </button>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- Expandable Existing Completion Requirements Panel -->
                                    <div class="collapse mt-3" id="{{ $panelId }}">
                                        <div class="p-3 rounded-3 bg-light border">
                                            <div class="d-flex align-items-center justify-content-between mb-2">
                                                <span class="fw-bold text-uppercase small text-success"><i class="bi bi-list-check me-1"></i> Completion Requirements (Moving to Next Stage)</span>
                                                <span class="badge bg-white text-secondary border small">Recipe Version Locked Once Approved</span>
                                            </div>
                                            <div class="row g-3 align-items-center">
                                                <div class="col-md-3 col-12">
                                                    <label class="form-label small mb-1">Minimum Repetitions</label>
                                                    <input type="number" min="1" max="20" name="min_repetitions[{{ $idx }}]" value="{{ $rs->min_repetitions ?? 1 }}" class="form-control form-control-sm" {{ $isReadOnly ? 'disabled' : '' }}>
                                                </div>
                                                <div class="col-md-3 col-12">
                                                    <div class="form-check form-switch mt-md-3">
                                                        <input class="form-check-input" type="checkbox" name="qc_required[{{ $idx }}]" value="1" id="qc_req_{{ $idx }}" {{ $rs->qc_required ? 'checked' : '' }} {{ $isReadOnly ? 'disabled' : '' }}>
                                                        <label class="form-check-label small fw-semibold" for="qc_req_{{ $idx }}">QC Approval Required</label>
                                                    </div>
                                                </div>
                                                <div class="col-md-3 col-12">
                                                    <div class="form-check form-switch mt-md-3">
                                                        <input class="form-check-input" type="checkbox" name="supervisor_auth_required[{{ $idx }}]" value="1" id="sup_auth_{{ $idx }}" {{ $rs->supervisor_auth_required ? 'checked' : '' }} {{ $isReadOnly ? 'disabled' : '' }}>
                                                        <label class="form-check-label small fw-semibold" for="sup_auth_{{ $idx }}">Supervisor Authorization Required</label>
                                                    </div>
                                                </div>
                                                <div class="col-md-3 col-12">
                                                    <div class="form-check form-switch mt-md-3">
                                                        <input class="form-check-input" type="checkbox" name="is_optional[{{ $idx }}]" value="1" id="opt_{{ $idx }}" {{ $rs->is_optional ? 'checked' : '' }} {{ $isReadOnly ? 'disabled' : '' }}>
                                                        <label class="form-check-label small" for="opt_{{ $idx }}">Optional Stage</label>
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label small mb-1">Parameter Acceptance Criteria</label>
                                                    <select name="acceptance_parameter_ids[{{ $idx }}][]" class="form-select form-select-sm" multiple style="min-height: 70px;" {{ $isReadOnly ? 'disabled' : '' }}>
                                                        @foreach($mappedParams as $param)
                                                            <option value="{{ $param->id }}" {{ in_array((int) $param->id, array_map('intval', $acceptIds), true) ? 'selected' : '' }}>
                                                                {{ $param->name }} ({{ $param->uom }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>

                                            <!-- Expected Process Conditions -->
                                            <div class="mt-3 pt-2 border-top">
                                                <div class="d-flex justify-content-between align-items-center mb-2">
                                                    <label class="form-label small mb-0">Expected Process Conditions (Parameter + Operator + Target + Optional Hold Time)</label>
                                                    @if(!$isReadOnly)
                                                        <button type="button" class="btn btn-sm btn-outline-success py-0 px-2" onclick="addProcessConditionRow({{ $idx }})">
                                                            <i class="bi bi-plus-lg"></i> Add Condition
                                                        </button>
                                                    @endif
                                                </div>
                                                <div id="procCondContainer_{{ $idx }}">
                                                    @foreach($procConds as $cIdx => $cond)
                                                        <div class="row g-2 mb-2 align-items-center proc-cond-row">
                                                            <div class="col-md-3 col-12">
                                                                <select name="expected_process_conditions[{{ $idx }}][{{ $cIdx }}][parameter_id]" class="form-select form-select-sm" {{ $isReadOnly ? 'disabled' : '' }}>
                                                                    <option value="">Select Parameter</option>
                                                                    @foreach($parameters ?? [] as $param)
                                                                        <option value="{{ $param->id }}" {{ ($cond['parameter_id'] ?? null) == $param->id ? 'selected' : '' }}>{{ $param->name }} ({{ $param->uom }})</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                            <div class="col-md-2 col-12">
                                                                <select name="expected_process_conditions[{{ $idx }}][{{ $cIdx }}][operator]" class="form-select form-select-sm" {{ $isReadOnly ? 'disabled' : '' }}>
                                                                    @foreach(['=', '>', '>=', '<', '<=', 'between'] as $op)
                                                                        <option value="{{ $op }}" {{ ($cond['operator'] ?? '=') === $op ? 'selected' : '' }}>{{ $op }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                            <div class="col-md-2 col-12">
                                                                <input type="text" name="expected_process_conditions[{{ $idx }}][{{ $cIdx }}][value]" value="{{ $cond['value'] ?? '' }}" class="form-control form-control-sm" placeholder="Value / Min" {{ $isReadOnly ? 'disabled' : '' }}>
                                                            </div>
                                                            <div class="col-md-2 col-12">
                                                                <input type="text" name="expected_process_conditions[{{ $idx }}][{{ $cIdx }}][max_value]" value="{{ $cond['max_value'] ?? '' }}" class="form-control form-control-sm" placeholder="Max (if between)" {{ $isReadOnly ? 'disabled' : '' }}>
                                                            </div>
                                                            <div class="col-md-2 col-12">
                                                                <input type="number" min="0" name="expected_process_conditions[{{ $idx }}][{{ $cIdx }}][hold_time_minutes]" value="{{ $cond['hold_time_minutes'] ?? '' }}" class="form-control form-control-sm" placeholder="Hold (mins)" {{ $isReadOnly ? 'disabled' : '' }}>
                                                            </div>
                                                            @if(!$isReadOnly)
                                                                <div class="col-md-1 col-12 text-end">
                                                                    <button type="button" class="btn btn-sm btn-icon btn-outline-danger" onclick="this.closest('.proc-cond-row').remove()"><i class="bi bi-x-lg"></i></button>
                                                                </div>
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div id="emptyNotice" class="text-center py-5 text-muted">
                                    No process stages added yet. Click <strong>+</strong> on any stage from Available Stages.
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between mb-4">
            <a href="{{ route('recipe.builder.step', ['recipe' => $recipe->id, 'step' => 1]) }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
            @if(!$isReadOnly)
                <button type="submit" class="btn btn-primary-sattva">Save &amp; Proceed to Activities <i class="bi bi-arrow-right ms-1"></i></button>
            @else
                <a href="{{ route('recipe.builder.step', ['recipe' => $recipe->id, 'step' => 3]) }}" class="btn btn-primary-sattva">Next Step <i class="bi bi-arrow-right ms-1"></i></a>
            @endif
        </div>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
<script>
const stagesMasterMap = @json($stagesPayload);
const fallbackParametersList = @json(($parameters ?? collect())->map(fn($p) => ['id' => $p->id, 'name' => $p->name, 'uom' => $p->uom])->values());
const isReadOnlyBuilder = @json($isReadOnly);

function buildParamOptionsHtml(params) {
    return (params || []).map(p => {
        const uomPart = p.uom ? ` (${p.uom})` : '';
        return `<option value="${p.id}">${p.name}${uomPart}</option>`;
    }).join('');
}

const fallbackParametersHtml = buildParamOptionsHtml(fallbackParametersList);

document.addEventListener('DOMContentLoaded', function () {
    const el = document.getElementById('stagesContainer');
    if (el && !isReadOnlyBuilder) {
        Sortable.create(el, {
            handle: '.drag-handle',
            animation: 150,
            onEnd: function () {
                updateSequenceBadges();
                syncStageFlowToServer();
            }
        });
    }

    const searchInput = document.getElementById('availableStagesSearch');
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const q = searchInput.value.trim().toLowerCase();
            document.querySelectorAll('.available-stage-item').forEach(function (item) {
                const hay = item.dataset.search || '';
                item.classList.toggle('d-none', q !== '' && !hay.includes(q));
            });
        });
    }

    refreshAvailableStageStates();
});

function updateSequenceBadges() {
    const rows = document.querySelectorAll('#stagesContainer .stage-row');
    rows.forEach((row, i) => {
        const badge = row.querySelector('.sequence-badge');
        if (badge) badge.textContent = String(i + 1);
    });
}

function refreshAvailableStageStates() {
    const counts = {};
    document.querySelectorAll('#stagesContainer .stage-row').forEach(row => {
        const sid = String(row.getAttribute('data-id'));
        counts[sid] = (counts[sid] || 0) + 1;
    });

    document.querySelectorAll('.available-stage-item').forEach(item => {
        const sid = String(item.dataset.stageId);
        const allowMulti = item.dataset.allowMulti === '1';
        const btn = item.querySelector('.add-stage-btn');
        if (!btn) return;

        const isBlocked = !allowMulti && (counts[sid] || 0) > 0;
        if (isBlocked) {
            btn.disabled = true;
            btn.classList.remove('btn-outline-success');
            btn.classList.add('btn-outline-secondary', 'disabled');
            btn.style.padding = '0 10px';
            btn.textContent = 'Added';
        } else {
            btn.disabled = false;
            btn.classList.remove('btn-outline-secondary', 'disabled');
            btn.classList.add('btn-outline-success');
            btn.style.padding = '0';
            btn.innerHTML = '<i class="bi bi-plus-lg"></i>';
        }
    });
}

async function syncStageFlowToServer() {
    if (isReadOnlyBuilder) return;
    const form = document.getElementById('stageFlowForm');
    const statusEl = document.getElementById('stageFlowSyncStatus');
    if (!form) return;

    if (statusEl) {
        statusEl.innerHTML = '<span class="spinner-border spinner-border-sm text-success me-1"></span> Syncing...';
    }

    try {
        const formData = new FormData(form);
        const res = await fetch(form.action, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            body: formData
        });
        const data = await res.json();
        if (res.ok && data.success && Array.isArray(data.stages)) {
            data.stages.forEach(st => {
                const row = document.querySelector(`#stagesContainer .stage-row[data-idx="${st.idx}"]`);
                if (row) {
                    const idInput = row.querySelector('.recipe-stage-id-input');
                    if (idInput) idInput.value = st.id;
                }
            });
            if (statusEl) {
                statusEl.innerHTML = '<span class="text-success"><i class="bi bi-check2-circle me-1"></i> Saved</span>';
            }
        } else {
            if (statusEl) {
                statusEl.innerHTML = '<span class="text-danger">' + (data.message || 'Sync failed') + '</span>';
            }
        }
    } catch (e) {
        if (statusEl) {
            statusEl.innerHTML = '<span class="text-warning">Sync pending save</span>';
        }
    }
}

function addProcessConditionRow(stageIdx) {
    const container = document.getElementById('procCondContainer_' + stageIdx);
    if (!container) return;
    const cIdx = Date.now() + Math.floor(Math.random() * 1000);
    const div = document.createElement('div');
    div.className = 'row g-2 mb-2 align-items-center proc-cond-row';
    div.innerHTML = `
        <div class="col-md-3 col-12">
            <select name="expected_process_conditions[${stageIdx}][${cIdx}][parameter_id]" class="form-select form-select-sm">
                <option value="">Select Parameter</option>
                ${fallbackParametersHtml}
            </select>
        </div>
        <div class="col-md-2 col-12">
            <select name="expected_process_conditions[${stageIdx}][${cIdx}][operator]" class="form-select form-select-sm">
                <option value="=">=</option>
                <option value=">">&gt;</option>
                <option value=">=">&gt;=</option>
                <option value="<">&lt;</option>
                <option value="<=">&lt;=</option>
                <option value="between">between</option>
            </select>
        </div>
        <div class="col-md-2 col-12">
            <input type="text" name="expected_process_conditions[${stageIdx}][${cIdx}][value]" class="form-control form-control-sm" placeholder="Value / Min">
        </div>
        <div class="col-md-2 col-12">
            <input type="text" name="expected_process_conditions[${stageIdx}][${cIdx}][max_value]" class="form-control form-control-sm" placeholder="Max (if between)">
        </div>
        <div class="col-md-2 col-12">
            <input type="number" min="0" name="expected_process_conditions[${stageIdx}][${cIdx}][hold_time_minutes]" class="form-control form-control-sm" placeholder="Hold (mins)">
        </div>
        <div class="col-md-1 col-12 text-end">
            <button type="button" class="btn btn-sm btn-icon btn-outline-danger" onclick="this.closest('.proc-cond-row').remove()"><i class="bi bi-x-lg"></i></button>
        </div>
    `;
    container.appendChild(div);
}

function addStageToFlow(stageId) {
    if (isReadOnlyBuilder) return;
    const stageMeta = stagesMasterMap[stageId];
    if (!stageMeta) return;

    const existingCount = document.querySelectorAll(`#stagesContainer .stage-row[data-id="${stageId}"]`).length;
    if (!stageMeta.allow_multiple_entry && existingCount > 0) {
        return;
    }

    const emptyNotice = document.getElementById('emptyNotice');
    if (emptyNotice) emptyNotice.remove();

    const container = document.getElementById('stagesContainer');
    const rowIdx = Date.now() + Math.floor(Math.random() * 1000);
    const rowCount = container.querySelectorAll('.stage-row').length;
    const panelId = 'completionPanel_' + rowIdx;
    const acceptOptions = (stageMeta.parameters && stageMeta.parameters.length > 0)
        ? buildParamOptionsHtml(stageMeta.parameters)
        : fallbackParametersHtml;
    const qcChecked = stageMeta.qc_available ? 'checked' : '';

    const div = document.createElement('div');
    div.className = 'list-group-item p-3 stage-row border rounded-3 mb-3 bg-white';
    div.setAttribute('data-id', stageId);
    div.setAttribute('data-idx', rowIdx);
    div.innerHTML = `
        <input type="hidden" name="recipe_stage_ids[${rowIdx}]" class="recipe-stage-id-input" value="">
        <input type="hidden" name="stages[${rowIdx}]" value="${stageId}">
        <input type="hidden" name="qc_required_present[${rowIdx}]" value="1">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-grip-vertical fs-5 text-muted drag-handle" style="cursor: grab;"></i>
                <span class="badge bg-success rounded-2 sequence-badge d-inline-flex align-items-center justify-content-center"
                    style="min-width: 28px; height: 28px; font-size: 0.85rem;">${rowCount + 1}</span>
                <div>
                    <div class="fw-bold text-dark stage-title">${stageMeta.name}</div>
                    <small class="text-muted">Added</small>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                <input type="text" name="instructions[${rowIdx}]" class="form-control form-control-sm" placeholder="Stage instructions..." style="width: 190px;">
                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center"
                    style="width: 32px; height: 32px;"
                    data-bs-toggle="collapse" data-bs-target="#${panelId}" aria-expanded="false" title="Completion Requirements">
                    <i class="bi bi-chevron-down"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger d-inline-flex align-items-center justify-content-center"
                    style="width: 32px; height: 32px;"
                    onclick="confirmRemoveStage(this)" title="Remove stage">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        </div>
        <div class="collapse mt-3" id="${panelId}">
            <div class="p-3 rounded-3 bg-light border">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="fw-bold text-uppercase small text-success"><i class="bi bi-list-check me-1"></i> Completion Requirements (Moving to Next Stage)</span>
                    <span class="badge bg-white text-secondary border small">Recipe Version Locked Once Approved</span>
                </div>
                <div class="row g-3 align-items-center">
                    <div class="col-md-3 col-12">
                        <label class="form-label small mb-1">Minimum Repetitions</label>
                        <input type="number" min="1" max="20" name="min_repetitions[${rowIdx}]" value="1" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3 col-12">
                        <div class="form-check form-switch mt-md-3">
                            <input class="form-check-input" type="checkbox" name="qc_required[${rowIdx}]" value="1" id="qc_req_${rowIdx}" ${qcChecked}>
                            <label class="form-check-label small fw-semibold" for="qc_req_${rowIdx}">QC Approval Required</label>
                        </div>
                    </div>
                    <div class="col-md-3 col-12">
                        <div class="form-check form-switch mt-md-3">
                            <input class="form-check-input" type="checkbox" name="supervisor_auth_required[${rowIdx}]" value="1" id="sup_auth_${rowIdx}">
                            <label class="form-check-label small fw-semibold" for="sup_auth_${rowIdx}">Supervisor Authorization Required</label>
                        </div>
                    </div>
                    <div class="col-md-3 col-12">
                        <div class="form-check form-switch mt-md-3">
                            <input class="form-check-input" type="checkbox" name="is_optional[${rowIdx}]" value="1" id="opt_${rowIdx}">
                            <label class="form-check-label small" for="opt_${rowIdx}">Optional Stage</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small mb-1">Parameter Acceptance Criteria</label>
                        <select name="acceptance_parameter_ids[${rowIdx}][]" class="form-select form-select-sm" multiple style="min-height: 70px;">
                            ${acceptOptions}
                        </select>
                    </div>
                </div>
                <div class="mt-3 pt-2 border-top">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label small mb-0">Expected Process Conditions</label>
                        <button type="button" class="btn btn-sm btn-outline-success py-0 px-2" onclick="addProcessConditionRow(${rowIdx})">
                            <i class="bi bi-plus-lg"></i> Add Condition
                        </button>
                    </div>
                    <div id="procCondContainer_${rowIdx}"></div>
                </div>
            </div>
        </div>
    `;
    container.appendChild(div);
    updateSequenceBadges();
    refreshAvailableStageStates();
    syncStageFlowToServer();
}

function confirmRemoveStage(btn) {
    const row = btn.closest('.stage-row');
    if (!row) return;
    const stageTitle = row.querySelector('.stage-title')?.textContent?.trim() || 'this stage';

    if (typeof window.openConfirmModal === 'function') {
        window.openConfirmModal({
            title: 'Remove stage from flow?',
            subTitle: `Remove "${stageTitle}" and its mapped parameters from this recipe flow?`,
            iconHtml: '<i class="bi bi-trash-fill"></i>',
            iconBoxClass: 'bg-danger-subtle text-danger',
            confirmText: 'Yes, Remove',
            confirmBtnClass: 'btn-danger rounded-pill',
            onConfirm: function () {
                removeStageRow(row);
            }
        });
    } else {
        removeStageRow(row);
    }
}

function removeStageRow(row) {
    row.remove();
    updateSequenceBadges();
    refreshAvailableStageStates();

    const container = document.getElementById('stagesContainer');
    if (container && container.querySelectorAll('.stage-row').length === 0) {
        container.innerHTML = '<div id="emptyNotice" class="text-center py-5 text-muted">No process stages added yet. Click <strong>+</strong> on any stage from Available Stages.</div>';
    }

    syncStageFlowToServer();
}
</script>
@endsection
