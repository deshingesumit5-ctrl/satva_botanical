@extends('layouts.app')
@section('title', 'Recipe Builder - Step 4: Parameters')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="page-title">Recipe Specification Builder</h2>
            <p class="page-subtitle">Recipe: <strong>{{ $recipe->name }}</strong> | Step 4: Parameter Mapping</p>
        </div>
        <a href="{{ route('recipe.recipes.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Exit Builder</a>
    </div>

    {!! \App\Services\RecipeBuilderNav::render($step, $recipe->id) !!}

    <form action="{{ route('recipe.builder.save-step', ['recipe' => $recipe->id, 'step' => 4]) }}" method="POST">
        @csrf

        @if($recipeStages->isEmpty())
            <div class="card card-sattva mb-4">
                <div class="card-sattva-body p-5 text-center text-muted">
                    No stages configured in Step 2 yet. Please add stages in Stage Flow first.
                </div>
            </div>
        @else
            <div class="card card-sattva mb-4">
                <!-- Horizontally Scrollable Stage Tabs -->
                <div class="card-header bg-white border-bottom px-3 pt-3 pb-0">
                    <ul class="nav nav-tabs border-0 flex-nowrap overflow-auto pb-1 gap-1" id="parameterStageTabs" role="tablist">
                        @foreach($recipeStages as $sIdx => $rs)
                            <li class="nav-item flex-shrink-0" role="presentation">
                                <button class="nav-link d-inline-flex align-items-center gap-2 {{ $sIdx === 0 ? 'active fw-semibold text-success' : 'text-dark' }}"
                                    id="stage-tab-{{ $rs->id }}"
                                    data-bs-toggle="tab"
                                    data-bs-target="#stage-pane-{{ $rs->id }}"
                                    type="button"
                                    role="tab">
                                    <span>{{ $rs->stage->stage_name ?? $rs->stage->name ?? 'Stage' }}</span>
                                    <span class="badge bg-success rounded-2">{{ $rs->sequence_no }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="card-sattva-body p-4">
                    <div class="tab-content" id="parameterStageTabContent">
                        @foreach($recipeStages as $sIdx => $rs)
                            <div class="tab-pane fade {{ $sIdx === 0 ? 'show active' : '' }}" id="stage-pane-{{ $rs->id }}" role="tabpanel">
                                @if(!$isReadOnly)
                                    <!-- Top Add Parameter Card -->
                                    <div class="p-3 rounded-3 border bg-light mb-4">
                                        <div class="row g-2 align-items-end">
                                            <div class="col-md-5 col-12">
                                                <label class="form-label">Select Parameter</label>
                                                <select id="pickerParam_{{ $rs->id }}" class="form-select">
                                                    <option value="">-- Choose Parameter --</option>
                                                    @foreach($parameters as $param)
                                                        <option value="{{ $param->id }}"
                                                            data-name="{{ $param->name }}"
                                                            data-uom="{{ $param->uom }}">
                                                            {{ $param->name }}{{ $param->uom ? ' (' . $param->uom . ')' : '' }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-2 col-6">
                                                <label class="form-label">Min</label>
                                                <input type="number" step="0.01" id="pickerMin_{{ $rs->id }}" class="form-control" placeholder="Min">
                                            </div>
                                            <div class="col-md-2 col-6">
                                                <label class="form-label">Max</label>
                                                <input type="number" step="0.01" id="pickerMax_{{ $rs->id }}" class="form-control" placeholder="Max">
                                            </div>
                                            <div class="col-md-1 col-6 d-flex align-items-center pb-2">
                                                <div class="form-check mb-0">
                                                    <input class="form-check-input" type="checkbox" id="pickerMand_{{ $rs->id }}" value="1">
                                                    <label class="form-check-label small fw-semibold" for="pickerMand_{{ $rs->id }}">Mandatory</label>
                                                </div>
                                            </div>
                                            <div class="col-md-2 col-6 text-md-end">
                                                <button type="button" class="btn btn-primary-sattva w-100" onclick="addParamRow({{ $rs->id }})">
                                                    Add
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                <!-- Parameter Table (cards on mobile) -->
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle mb-0 table-responsive-cards">
                                        <thead class="table-light">
                                            <tr>
                                                <th width="34%">Parameter</th>
                                                <th width="20%">Min</th>
                                                <th width="20%">Max</th>
                                                <th width="14%">Mandatory</th>
                                                @if(!$isReadOnly)<th width="12%" class="text-end">Action</th>@endif
                                            </tr>
                                        </thead>
                                        <tbody id="paramRows_{{ $rs->id }}">
                                            @forelse($rs->parameters as $idx => $p)
                                                <tr>
                                                    <td data-label="Parameter">
                                                        <input type="hidden" name="parameters[{{ $rs->id }}][{{ $idx }}][parameter_id]" value="{{ $p->parameter_id }}">
                                                        <input type="hidden" name="parameters[{{ $rs->id }}][{{ $idx }}][target_value]" value="{{ $p->target_value }}">
                                                        <input type="hidden" name="parameters[{{ $rs->id }}][{{ $idx }}][deviation_action]" value="{{ $p->deviation_action ?? 'Warning' }}">
                                                        <span class="fw-semibold text-dark">{{ $p->parameter->name ?? 'Parameter' }}</span>
                                                        @if($p->parameter?->uom)
                                                            <span class="badge bg-light text-secondary border ms-1">{{ $p->parameter->uom }}</span>
                                                        @endif
                                                    </td>
                                                    <td data-label="Min">
                                                        <input type="number" step="0.01" name="parameters[{{ $rs->id }}][{{ $idx }}][min_value]"
                                                            class="form-control form-control-sm" value="{{ $p->min_value }}" placeholder="Min" {{ $isReadOnly ? 'disabled' : '' }}>
                                                    </td>
                                                    <td data-label="Max">
                                                        <input type="number" step="0.01" name="parameters[{{ $rs->id }}][{{ $idx }}][max_value]"
                                                            class="form-control form-control-sm" value="{{ $p->max_value }}" placeholder="Max" {{ $isReadOnly ? 'disabled' : '' }}>
                                                    </td>
                                                    <td data-label="Mandatory">
                                                        <div class="form-check d-inline-block mb-0">
                                                            <input class="form-check-input" type="checkbox" name="parameters[{{ $rs->id }}][{{ $idx }}][is_mandatory]"
                                                                value="1" {{ $p->is_mandatory ? 'checked' : '' }} {{ $isReadOnly ? 'disabled' : '' }}>
                                                        </div>
                                                    </td>
                                                    @if(!$isReadOnly)
                                                        <td data-label="Action" class="text-end">
                                                            <button type="button" class="btn btn-sm btn-danger" onclick="removeParamRow(this, {{ $rs->id }})">Remove</button>
                                                        </td>
                                                    @endif
                                                </tr>
                                            @empty
                                                <tr class="no-data">
                                                    <td colspan="{{ $isReadOnly ? 4 : 5 }}" class="text-muted text-center py-4">No monitored parameters configured for this stage.</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        <div class="d-flex justify-content-between mb-4">
            <a href="{{ route('recipe.builder.step', ['recipe' => $recipe->id, 'step' => 3]) }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
            @if(!$isReadOnly)
                <button type="submit" class="btn btn-primary-sattva">Save &amp; Continue <i class="bi bi-arrow-right ms-1"></i></button>
            @else
                <a href="{{ route('recipe.builder.step', ['recipe' => $recipe->id, 'step' => 5]) }}" class="btn btn-primary-sattva">Next Step <i class="bi bi-arrow-right ms-1"></i></a>
            @endif
        </div>
    </form>
</div>

<script>
let step4RowCounter = Date.now();

function addParamRow(rsId) {
    const paramSelect = document.getElementById('pickerParam_' + rsId);
    const minInput = document.getElementById('pickerMin_' + rsId);
    const maxInput = document.getElementById('pickerMax_' + rsId);
    const mandCheck = document.getElementById('pickerMand_' + rsId);
    const tbody = document.getElementById('paramRows_' + rsId);
    if (!paramSelect || !tbody) return;

    const paramId = paramSelect.value;
    if (!paramId) {
        paramSelect.focus();
        return;
    }

    const opt = paramSelect.options[paramSelect.selectedIndex];
    const paramName = opt?.dataset.name || opt?.textContent || 'Parameter';
    const paramUom = opt?.dataset.uom || '';
    const minVal = minInput ? minInput.value : '';
    const maxVal = maxInput ? maxInput.value : '';
    const isMand = mandCheck ? mandCheck.checked : false;

    const noData = tbody.querySelector('.no-data');
    if (noData) noData.remove();

    const idx = step4RowCounter++;
    const uomBadge = paramUom ? `<span class="badge bg-light text-secondary border ms-1">${paramUom}</span>` : '';

    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td data-label="Parameter">
            <input type="hidden" name="parameters[${rsId}][${idx}][parameter_id]" value="${paramId}">
            <input type="hidden" name="parameters[${rsId}][${idx}][target_value]" value="">
            <input type="hidden" name="parameters[${rsId}][${idx}][deviation_action]" value="Warning">
            <span class="fw-semibold text-dark">${paramName}</span>
            ${uomBadge}
        </td>
        <td data-label="Min">
            <input type="number" step="0.01" name="parameters[${rsId}][${idx}][min_value]" class="form-control form-control-sm" value="${minVal}" placeholder="Min">
        </td>
        <td data-label="Max">
            <input type="number" step="0.01" name="parameters[${rsId}][${idx}][max_value]" class="form-control form-control-sm" value="${maxVal}" placeholder="Max">
        </td>
        <td data-label="Mandatory">
            <div class="form-check d-inline-block mb-0">
                <input class="form-check-input" type="checkbox" name="parameters[${rsId}][${idx}][is_mandatory]" value="1" ${isMand ? 'checked' : ''}>
            </div>
        </td>
        <td data-label="Action" class="text-end">
            <button type="button" class="btn btn-sm btn-danger" onclick="removeParamRow(this, ${rsId})">Remove</button>
        </td>
    `;
    tbody.appendChild(tr);

    paramSelect.value = '';
    if (minInput) minInput.value = '';
    if (maxInput) maxInput.value = '';
    if (mandCheck) mandCheck.checked = false;
}

function removeParamRow(btn, rsId) {
    const tr = btn.closest('tr');
    const tbody = document.getElementById('paramRows_' + rsId);
    if (tr) tr.remove();
    if (tbody && tbody.querySelectorAll('tr').length === 0) {
        tbody.innerHTML = '<tr class="no-data"><td colspan="5" class="text-muted text-center py-4">No monitored parameters configured for this stage.</td></tr>';
    }
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('#parameterStageTabs button[data-bs-toggle="tab"]').forEach(function (tabBtn) {
        tabBtn.addEventListener('shown.bs.tab', function () {
            document.querySelectorAll('#parameterStageTabs button').forEach(b => {
                b.classList.remove('fw-semibold', 'text-success');
                b.classList.add('text-dark');
            });
            tabBtn.classList.add('fw-semibold', 'text-success');
            tabBtn.classList.remove('text-dark');
        });
    });
});
</script>
@endsection
