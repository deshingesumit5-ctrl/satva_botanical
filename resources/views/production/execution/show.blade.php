@extends('layouts.app')
@section('title', 'Execute Batch: ' . ($batch->batch_number ?? $batch->batch_no))
@section('content')
@php
    $stageLockStates = $stageLockStates ?? [];
    $completionEvaluation = $completionEvaluation ?? ['can_complete' => false, 'checklist' => [], 'operational_unmet' => [], 'unmet_reasons' => [], 'unmet_count' => 0, 'summary' => ''];
    $checklistItems = $completionEvaluation['checklist'] ?? [];
    $canCompleteStage = !empty($completionEvaluation['can_complete']);
    $canAuthorizeStage = auth()->user() && auth()->user()->hasPermission('Authorize Stage');
    $recipeStage = $activeExecution?->recipeStage;
    $stageHistory = $activeExecution
        ? $stageExecutions->where('recipe_stage_id', $activeExecution->recipe_stage_id)->values()
        : collect();
    $isActiveLocked = $activeExecution ? !empty($stageLockStates[$activeExecution->id]['locked']) : true;
    $isReadOnlyStage = !$activeExecution
        || $isActiveLocked
        || in_array($activeExecution->status, ['QC Pending', 'Completed', 'Approved', 'Skipped', 'Rework Required'], true);
    $isEditableInProgress = $activeExecution && !$isReadOnlyStage;
    $canOpenQc = auth()->user() && auth()->user()->hasAnyPermission(['qc.dashboard.view', 'qc.review.view', 'qc.history.view']);
    $nextStageExec = $activeExecution
        ? $stageExecutions->first(function ($se) use ($activeExecution, $stageLockStates) {
            return $se->sequence_no > $activeExecution->sequence_no && empty($stageLockStates[$se->id]['locked']);
        })
        : null;
    $batchNo = $batch->batch_number ?? $batch->batch_no;
    $plannedQty = $batch->planned_qty ?? $batch->planned_quantity ?? $batch->batch_size ?? 0;
    $batchUom = $batch->uom->symbol ?? $batch->uom->uom_code ?? 'KG';
    $inputMaterialCards = $inputMaterialCards ?? [];
    $availableLotsByMaterial = $availableLotsByMaterial ?? [];
    $outputMaterialRows = $outputMaterialRows ?? [];
    $totalStagesCount = $totalStagesCount ?? $stageExecutions->unique('sequence_no')->count();
    $completedStagesCount = $completedStagesCount ?? 0;
    $progressPercent = $progressPercent ?? 0;
@endphp

<style>
    .sattva-highlight-pulse {
        animation: sattvaSectionPulse 1.8s ease-out;
        box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.35) !important;
    }
    @keyframes sattvaSectionPulse {
        0% { box-shadow: 0 0 0 5px rgba(220, 53, 69, 0.55); }
        100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); }
    }
    .exec-meta-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));
        gap: 1rem;
    }
    .exec-meta-item {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 0.75rem 1rem;
    }
    .exec-meta-label {
        font-size: 0.7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        margin-bottom: 0.25rem;
    }
    .exec-meta-value {
        font-size: 0.95rem;
        font-weight: 700;
        color: #0f172a;
    }
    .material-alloc-card {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #ffffff;
        overflow: hidden;
    }
    .material-alloc-card-header {
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 0.8rem 1rem;
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 0.5rem;
    }
    .lot-alloc-grid-header {
        display: grid;
        grid-template-columns: minmax(220px, 2fr) minmax(150px, 1.1fr) minmax(150px, 1.1fr) 44px;
        gap: 0.75rem;
        padding: 0.55rem 1rem;
        background: #f1f5f9;
        border-bottom: 1px solid #e2e8f0;
        font-size: 0.74rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #475569;
    }
    .lot-alloc-row {
        display: grid;
        grid-template-columns: minmax(220px, 2fr) minmax(150px, 1.1fr) minmax(150px, 1.1fr) 44px;
        gap: 0.75rem;
        padding: 0.75rem 1rem;
        align-items: start;
        border-bottom: 1px solid #f1f5f9;
    }
    .lot-alloc-row:last-child {
        border-bottom: 0;
    }
    .lot-mobile-label {
        display: none;
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        margin-bottom: 0.25rem;
    }
    .std-range-pill {
        display: inline-flex;
        align-items: center;
        background-color: #0891b2;
        color: #ffffff;
        font-weight: 600;
        font-size: 0.78rem;
        padding: 0.25rem 0.6rem;
        border-radius: 6px;
        font-variant-numeric: tabular-nums;
    }
    .btn-remove-lot {
        width: 36px;
        height: 36px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 10px;
    }
    .exec-action-bar {
        position: sticky;
        bottom: 0;
        z-index: 20;
        background: rgba(255, 255, 255, 0.96);
        backdrop-filter: blur(6px);
        border-top: 1px solid #e2e8f0;
        padding: 1rem 1.25rem;
        margin: 0 -1.5rem -1.5rem -1.5rem;
    }
    @media (max-width: 767.98px) {
        .lot-alloc-grid-header {
            display: none;
        }
        .lot-alloc-row {
            grid-template-columns: 1fr;
            gap: 0.65rem;
            background: #ffffff;
            margin: 0.65rem;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.85rem;
        }
        .lot-mobile-label {
            display: block;
        }
        .lot-remove-cell {
            display: flex;
            justify-content: flex-end;
        }
        .exec-action-bar {
            margin: 0 -1rem -1rem -1rem;
            padding: 0.85rem 1rem;
        }
    }
</style>

<div class="container-fluid px-0">
    <!-- Top Page Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h2 class="page-title mb-0">Stage Execution</h2>
                <span class="badge-status badge-status-{{ strtolower(str_replace(' ', '-', $batch->status)) }}">{{ $batch->status }}</span>
            </div>
            <p class="page-subtitle mb-0">
                Production Execution (BMR Run) &middot; Batch <strong class="font-monospace text-dark">{{ $batchNo }}</strong>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('production.bmr.show', $batch) }}" class="btn btn-outline-info btn-sm px-3"><i class="bi bi-file-medical me-1"></i> Live BMR</a>
            <a href="{{ route('production.reconciliation.show', $batch) }}" class="btn btn-outline-warning btn-sm px-3"><i class="bi bi-calculator me-1"></i> Reconciliation</a>
            <a href="{{ route('production.batches.show', $batch) }}" class="btn btn-outline-secondary btn-sm px-3"><i class="bi bi-arrow-left me-1"></i> Batch Overview</a>
        </div>
    </div>

    <!-- Batch Summary & Overall Progress Card -->
    <div class="card card-sattva mb-3">
        <div class="card-sattva-body p-3">
            <div class="exec-meta-grid mb-3">
                <div class="exec-meta-item">
                    <div class="exec-meta-label">Batch Number</div>
                    <div class="exec-meta-value font-monospace text-success">{{ $batchNo }}</div>
                </div>
                <div class="exec-meta-item">
                    <div class="exec-meta-label">Product Name</div>
                    <div class="exec-meta-value">{{ $batch->product->name ?? '-' }}</div>
                </div>
                <div class="exec-meta-item">
                    <div class="exec-meta-label">Planned Batch Quantity</div>
                    <div class="exec-meta-value">{{ number_format((float) $plannedQty, 2) }} {{ $batchUom }}</div>
                </div>
                <div class="exec-meta-item">
                    <div class="exec-meta-label">Current Stage</div>
                    <div class="exec-meta-value">
                        @if($activeExecution)
                            Seq {{ $activeExecution->sequence_no }}: {{ $activeExecution->stage->name ?? $activeExecution->stage_name }}
                        @else
                            -
                        @endif
                    </div>
                </div>
                <div class="exec-meta-item">
                    <div class="exec-meta-label">Stage Progress</div>
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <span class="fw-bold small text-dark">{{ $completedStagesCount }} / {{ $totalStagesCount }} Stages</span>
                        <span class="badge bg-success-subtle text-success border border-success-subtle">{{ $progressPercent }}%</span>
                    </div>
                    <div class="progress" style="height: 6px;">
                        <div class="progress-bar bg-success" role="progressbar" style="width: {{ $progressPercent }}%;" aria-valuenow="{{ $progressPercent }}" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                </div>
            </div>

            <!-- Stage Navigation / Step Indicators -->
            <div class="d-flex overflow-auto gap-2 pt-2 border-top">
                @foreach($stageExecutions as $se)
                    @php
                        $lockInfo = $stageLockStates[$se->id] ?? ['locked' => false, 'tooltip' => null];
                        $isLocked = !empty($lockInfo['locked']);
                        $isActive = $activeExecution && $activeExecution->id == $se->id;
                        $isDone = in_array($se->status, ['Completed', 'Approved'], true);
                        $isSkipped = $se->status === 'Skipped';
                        $isQcPending = $se->status === 'QC Pending';
                        $isRework = $se->status === 'Rework Required';
                        $displayState = $isLocked ? 'Locked' : ($se->status === 'Pending' ? 'Ready' : $se->status);
                        $stageLabel = $se->stage->name ?? $se->stage->stage_name ?? $se->stage_name ?? 'Stage';
                        if ($se->execution_number > 1) {
                            $stageLabel .= " (#{$se->execution_number})";
                        }
                    @endphp

                    @if($isLocked)
                        <span class="btn btn-sm text-nowrap btn-light text-muted border opacity-75 stage-tab-locked"
                            style="cursor: not-allowed;"
                            data-bs-toggle="tooltip"
                            data-bs-placement="top"
                            title="{{ $lockInfo['tooltip'] ?? 'Complete previous stage first' }}"
                            aria-disabled="true">
                            <i class="bi bi-lock-fill text-secondary me-1"></i>
                            Seq {{ $se->sequence_no }}: {{ $stageLabel }}
                            <span class="badge bg-secondary-subtle text-secondary ms-1">Locked</span>
                        </span>
                    @else
                        @php
                            $pillClass = $isActive
                                ? 'btn-primary-sattva text-white fw-bold shadow-sm'
                                : ($isDone
                                    ? 'btn-light text-success border-success-subtle'
                                    : ($isQcPending
                                        ? 'btn-warning-subtle text-warning-emphasis border-warning-subtle'
                                        : ($isRework
                                            ? 'btn-danger-subtle text-danger-emphasis border-danger-subtle'
                                            : 'btn-light text-dark border')));
                        @endphp
                        <a href="{{ route('production.execution.show', ['batch' => $batch->id, 'stage_execution_id' => $se->id]) }}"
                            class="btn btn-sm text-nowrap {{ $pillClass }}">
                            @if($isDone)
                                <i class="bi bi-check-circle-fill me-1"></i>
                            @elseif($isQcPending)
                                <i class="bi bi-hourglass-split me-1"></i>
                            @elseif($isRework)
                                <i class="bi bi-arrow-repeat me-1"></i>
                            @elseif($isSkipped)
                                <i class="bi bi-skip-forward-fill me-1"></i>
                            @else
                                <i class="bi bi-play-circle-fill me-1"></i>
                            @endif
                            Seq {{ $se->sequence_no }}: {{ $stageLabel }}
                            <span class="badge {{ $isActive ? 'bg-white text-success' : 'bg-light text-secondary border' }} ms-1">{{ $displayState }}</span>
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    </div>

    @if($activeExecution)
    @if($activeExecution->status === 'QC Pending' || $activeExecution->qcRequest)
        <div class="alert {{ $activeExecution->status === 'QC Pending' ? 'alert-warning' : 'alert-info' }} d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3" id="qc-status-box">
            <div>
                <i class="bi {{ $activeExecution->status === 'QC Pending' ? 'bi-hourglass-split' : 'bi-shield-check' }} me-1"></i>
                @if($activeExecution->qcRequest)
                    <strong>QC Request:</strong>
                    @if($canOpenQc)
                        <a href="{{ route('qc.show', $activeExecution->qcRequest) }}" class="fw-bold font-monospace text-decoration-underline">
                            {{ $activeExecution->qcRequest->qc_request_number }}
                        </a>
                    @else
                        <span class="fw-bold font-monospace">{{ $activeExecution->qcRequest->qc_request_number }}</span>
                    @endif
                    <span class="ms-2"><x-status-badge :status="$activeExecution->qcRequest->status" /></span>
                    @if($activeExecution->status === 'QC Pending')
                        <span class="ms-2 small">Waiting for QC Manager approval. Next stage remains locked until QC Approves.</span>
                    @endif
                @else
                    <strong>QC Pending:</strong> Next stage remains locked until QC Approves.
                @endif
            </div>
            @if($activeExecution->qcRequest && $canOpenQc)
                <a href="{{ route('qc.show', $activeExecution->qcRequest) }}" class="btn btn-sm btn-primary-sattva">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Open QC Request {{ $activeExecution->qcRequest->qc_request_number }}
                </a>
            @endif
        </div>
    @endif

    @php
        $isChecklistGreen = $canCompleteStage || (in_array($activeExecution->status, ['Completed', 'Approved'], true) && ($completionEvaluation['unmet_count'] ?? 0) === 0);
    @endphp

    <!-- Stage Completion Requirements Checklist Card -->
    <div class="card card-sattva mb-4 border-start border-4 {{ $isChecklistGreen ? 'border-success' : 'border-warning' }}" id="stageCompletionChecklistCard">
        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-clipboard2-check-fill {{ $isChecklistGreen ? 'text-success' : 'text-warning' }} fs-5"></i>
                <div>
                    <h6 class="mb-0 fw-bold text-dark">Stage Completion Requirements</h6>
                    <small class="text-muted">All applicable mandatory conditions must be satisfied before submitting this stage.</small>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                @if(in_array($activeExecution->status, ['In Progress', 'Completed', 'Rework Required'], true))
                    <form action="{{ route('production.execution.add-repetition', ['batch' => $batch->id, 'stageExecution' => $activeExecution->id]) }}" method="POST" class="d-inline" id="add-repetition-btn">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-plus-circle me-1"></i> Add Repetition (Current: #{{ $activeExecution->execution_number }})
                        </button>
                    </form>
                @endif

                @if($recipeStage && $recipeStage->supervisor_auth_required && empty($activeExecution->supervisor_authorized_at))
                    @if($canAuthorizeStage)
                        <form action="{{ route('production.execution.authorize-stage', ['batch' => $batch->id, 'stageExecution' => $activeExecution->id]) }}" method="POST" class="d-inline" id="authorize-stage-btn">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-primary-sattva">
                                <i class="bi bi-shield-check me-1"></i> Authorize Stage
                            </button>
                        </form>
                    @else
                        <span class="badge bg-warning-subtle text-warning-emphasis border px-3 py-2" id="authorize-stage-btn">
                            <i class="bi bi-lock me-1"></i> Awaits Supervisor Authorization
                        </span>
                    @endif
                @endif

                @if($recipeStage && ($recipeStage->is_optional || $recipeStage->is_conditional) && !in_array($activeExecution->status, ['Completed', 'Skipped', 'QC Pending'], true))
                    <form action="{{ route('production.execution.skip-stage', ['batch' => $batch->id, 'stageExecution' => $activeExecution->id]) }}" method="POST" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-skip-forward me-1"></i> Skip Optional Stage
                        </button>
                    </form>
                @endif
            </div>
        </div>
        <div class="card-sattva-body p-3" id="stageChecklistCardBody">
            @include('production.execution._checklist', [
                'batch'                => $batch,
                'activeExecution'      => $activeExecution,
                'completionEvaluation' => $completionEvaluation,
                'stageHistory'         => $stageHistory,
            ])
        </div>
    </div>

    <!-- Main Stage Execution Card -->
    <div class="card card-sattva mb-4">
        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge bg-dark">Seq {{ $activeExecution->sequence_no }}</span>
                    <span class="fw-bold fs-5 text-dark">Stage: {{ $activeExecution->stage->name ?? $activeExecution->stage_name ?? 'Stage' }}</span>
                    <span class="badge bg-light text-dark border">Execution #{{ $activeExecution->execution_number }} ({{ $activeExecution->execution_type }})</span>
                    <span class="badge-status badge-status-{{ strtolower(str_replace(' ', '-', $activeExecution->status)) }}">{{ $activeExecution->status }}</span>
                </div>
                <div class="small text-muted mt-1">
                    Batch No: <strong class="font-monospace text-dark">{{ $batchNo }}</strong>
                    @if($activeExecution->inventory_deducted_at)
                        <span class="badge bg-success-subtle text-success border border-success-subtle ms-2">
                            <i class="bi bi-check2-all me-1"></i>Inventory Deducted ({{ $activeExecution->inventory_deducted_at->format('d-m-Y H:i') }})
                        </span>
                    @endif
                </div>
            </div>
            <div class="d-flex gap-2">
                @if(in_array($activeExecution->status, ['Pending', 'Ready'], true))
                    <form action="{{ route('production.execution.start-stage', ['batch' => $batch->id, 'stageExecution' => $activeExecution->id]) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-play-fill me-1"></i> Start Stage</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="card-sattva-body p-4">
            <form id="stageExecutionForm"
                action="{{ route('production.execution.save-stage', ['batch' => $batch->id, 'stageExecution' => $activeExecution->id]) }}"
                data-save-url="{{ route('production.execution.save-stage', ['batch' => $batch->id, 'stageExecution' => $activeExecution->id]) }}"
                data-complete-url="{{ route('production.execution.complete-stage', ['batch' => $batch->id, 'stageExecution' => $activeExecution->id]) }}"
                data-lots-url="{{ route('production.execution.material-lots', ['batch' => $batch->id]) }}"
                data-readonly="{{ $isReadOnlyStage ? '1' : '0' }}"
                method="POST">
                @csrf

                <!-- 1. Input Materials & Multi-Lot Allocation (Section D) -->
                <div class="mb-4" id="section-d">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                        <div>
                            <h6 class="fw-bold text-dark mb-0"><i class="bi bi-boxes text-success me-2"></i>Input Materials</h6>
                            <small class="text-muted">Select inventory lots and allocate actual quantities consumed for this stage.</small>
                        </div>
                        <span class="badge bg-light text-secondary border">
                            <i class="bi bi-shield-check text-success me-1"></i>Real-time Inventory Validation
                        </span>
                    </div>

                    @if(!empty($inputMaterialCards))
                        @php $execUomPrecisions = \App\Models\Uom::pluck('decimal_precision', 'id'); @endphp
                        <div class="d-flex flex-column gap-3" id="inputMaterialsContainer">
                            @foreach($inputMaterialCards as $card)
                                @php
                                    $matId = $card['material_id'];
                                    $matLots = $availableLotsByMaterial[$matId] ?? [];
                                    $uomLabel = $card['uom_label'];
                                    $cardPrecision = (int) ($execUomPrecisions[$card['uom_id'] ?? 0] ?? 3);
                                    $savedRows = $card['rows'];
                                    $initialRows = $savedRows->count() > 0 ? $savedRows : collect([null]);
                                    $totalAllocatedForMat = (float) $savedRows->sum('actual_consumed_qty');
                                @endphp
                                    <div class="material-alloc-card"
                                    data-material-card="{{ $matId }}"
                                    data-material-name="{{ $card['material_name'] }}"
                                    data-uom="{{ $uomLabel }}"
                                    data-uom-id="{{ $card['uom_id'] }}"
                                    data-uom-precision="{{ $cardPrecision }}"
                                    data-non-inventory="{{ empty($card['is_inventory_item']) ? '1' : '0' }}"
                                    data-planned="{{ $card['planned_qty'] }}"
                                    data-mandatory="{{ $card['is_mandatory'] ? '1' : '0' }}">
                                    <div class="material-alloc-card-header">
                                        <div class="d-flex align-items-center flex-wrap gap-2">
                                            <span class="fw-bold text-dark fs-6">{{ $card['material_name'] }}</span>
                                            @if($card['material_code'])
                                                <span class="badge bg-light text-secondary border font-monospace">{{ $card['material_code'] }}</span>
                                            @endif
                                            @if(isset($card['is_inventory_item']) && !$card['is_inventory_item'])
                                                <span class="badge bg-info-subtle text-info border border-info-subtle">Non-Inventory</span>
                                            @endif
                                            @if($card['is_mandatory'])
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Required</span>
                                            @else
                                                <span class="badge bg-secondary-subtle text-secondary">Optional</span>
                                            @endif
                                            @if($card['planned_qty'] > 0)
                                                <span class="small text-muted">
                                                    BOM Planned: <strong>{{ $card['planned_qty_formatted'] }} {{ $uomLabel }}</strong>
                                                </span>
                                            @endif
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge {{ $totalAllocatedForMat > 0 ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-light text-dark border' }} px-2 py-1"
                                                data-material-total-badge="{{ $matId }}">
                                                Total Allocated: <strong data-material-total="{{ $matId }}">{{ number_format($totalAllocatedForMat, 2) }}</strong> {{ $uomLabel }}
                                            </span>
                                        </div>
                                    </div>

                                    @if(isset($card['is_inventory_item']) && !$card['is_inventory_item'])
                                        @php
                                            $directRow = $savedRows->first();
                                            $directRowId = $directRow?->id;
                                            $directQty = $directRow && (float) $directRow->actual_consumed_qty > 0 ? (float) $directRow->actual_consumed_qty : '';
                                            $directConsumed = $directRow && $directRow->status === 'Consumed';
                                            $directDisabled = $isReadOnlyStage || $directConsumed;
                                        @endphp
                                        <div class="p-3 bg-white">
                                            <div class="row g-2 align-items-center" data-lot-row data-row-index="0" data-consumed="{{ $directConsumed ? '1' : '0' }}">
                                                <input type="hidden" name="material_allocations[{{ $matId }}][0][id]" value="{{ $directRowId }}">
                                                <input type="hidden" name="material_allocations[{{ $matId }}][0][material_id]" value="{{ $matId }}">
                                                <input type="hidden" name="material_allocations[{{ $matId }}][0][uom_id]" value="{{ $card['uom_id'] }}">
                                                <input type="hidden" name="material_allocations[{{ $matId }}][0][stock_lot_id]" value="">
                                                <div class="col-md-5">
                                                    <span class="small text-muted">Direct Charged Quantity (recorded on batch only, no stock lot)</span>
                                                </div>
                                                <div class="col-md-4">
                                                    <div class="input-group input-group-sm">
                                                        <input type="number" step="{{ \App\Models\Uom::stepForPrecision($cardPrecision) }}" data-fixed-uom-precision="{{ $cardPrecision }}" min="0"
                                                            name="material_allocations[{{ $matId }}][0][allocate_qty]"
                                                            class="form-control form-control-sm lot-allocate-input"
                                                            data-material-id="{{ $matId }}"
                                                            value="{{ $directQty !== '' ? $directQty : '' }}"
                                                            placeholder="Charged qty"
                                                            {{ $directDisabled ? 'readonly disabled' : '' }}>
                                                        <span class="input-group-text bg-light text-muted">{{ $uomLabel }}</span>
                                                    </div>
                                                    @if($directConsumed)
                                                        <input type="hidden" name="material_allocations[{{ $matId }}][0][allocate_qty]" value="{{ $directQty }}">
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    @else
                                    <div class="lot-alloc-grid-header">
                                        <div>Lot No</div>
                                        <div>Available Qty</div>
                                        <div>Allocate Qty ({{ $uomLabel }})</div>
                                        <div class="text-center">Action</div>
                                    </div>

                                    <div class="lot-rows-container" data-lot-rows="{{ $matId }}">
                                        @foreach($initialRows as $rIdx => $consRow)
                                            @php
                                                $rowId = $consRow?->id;
                                                $selectedLotId = $consRow?->stock_lot_id;
                                                $allocQty = $consRow && (float) $consRow->actual_consumed_qty > 0 ? (float) $consRow->actual_consumed_qty : '';
                                                $isConsumedRow = $consRow && $consRow->status === 'Consumed';
                                                $selectedLotObj = collect($matLots)->firstWhere('id', (int) $selectedLotId);
                                                $availDisplay = $selectedLotObj ? $selectedLotObj['available_qty_formatted'] : '';
                                                $rowDisabled = $isReadOnlyStage || $isConsumedRow;
                                            @endphp
                                            <div class="lot-alloc-row" data-lot-row data-row-index="{{ $rIdx }}" data-consumed="{{ $isConsumedRow ? '1' : '0' }}">
                                                <input type="hidden" name="material_allocations[{{ $matId }}][{{ $rIdx }}][id]" value="{{ $rowId }}" data-field="id">
                                                <input type="hidden" name="material_allocations[{{ $matId }}][{{ $rIdx }}][material_id]" value="{{ $matId }}" data-field="material_id">
                                                <input type="hidden" name="material_allocations[{{ $matId }}][{{ $rIdx }}][uom_id]" value="{{ $card['uom_id'] }}" data-field="uom_id">

                                                <div>
                                                    <span class="lot-mobile-label">Lot No</span>
                                                    <select name="material_allocations[{{ $matId }}][{{ $rIdx }}][stock_lot_id]"
                                                        class="form-select form-select-sm lot-select"
                                                        data-material-id="{{ $matId }}"
                                                        data-field="stock_lot_id"
                                                        {{ $rowDisabled ? 'disabled' : '' }}>
                                                        <option value="">Select lot...</option>
                                                        @foreach($matLots as $lotOpt)
                                                            <option value="{{ $lotOpt['id'] }}"
                                                                data-available="{{ $lotOpt['available_qty'] }}"
                                                                data-available-formatted="{{ $lotOpt['available_qty_formatted'] }}"
                                                                data-warehouse="{{ $lotOpt['warehouse_name'] }}"
                                                                data-expiry="{{ $lotOpt['expiry_date'] ?? '' }}"
                                                                {{ (int) $selectedLotId === (int) $lotOpt['id'] ? 'selected' : '' }}>
                                                                {{ $lotOpt['lot_number'] }} (Avail: {{ $lotOpt['available_qty_formatted'] }} {{ $lotOpt['uom'] ?: $uomLabel }} &middot; {{ $lotOpt['warehouse_name'] }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    @if($isConsumedRow)
                                                        <input type="hidden" name="material_allocations[{{ $matId }}][{{ $rIdx }}][stock_lot_id]" value="{{ $selectedLotId }}">
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle mt-1">
                                                            <i class="bi bi-check-circle me-1"></i>Consumed
                                                        </span>
                                                    @elseif(empty($matLots))
                                                        <small class="text-danger d-block mt-1">No active stock lots available for {{ $card['material_name'] }}.</small>
                                                    @endif
                                                </div>

                                                <div>
                                                    <span class="lot-mobile-label">Available Qty</span>
                                                    <div class="input-group input-group-sm">
                                                        <input type="text"
                                                            class="form-control form-control-sm lot-available-display bg-light fw-semibold"
                                                            value="{{ $availDisplay }}"
                                                            placeholder="-"
                                                            readonly>
                                                        <span class="input-group-text bg-light text-muted">{{ $uomLabel }}</span>
                                                    </div>
                                                    <small class="text-muted d-block mt-1 lot-remaining-hint"></small>
                                                </div>

                                                <div>
                                                    <span class="lot-mobile-label">Allocate Qty ({{ $uomLabel }})</span>
                                                    <div class="input-group input-group-sm">
                                                        <input type="number"
                                                            step="{{ \App\Models\Uom::stepForPrecision($cardPrecision) }}"
                                                            data-fixed-uom-precision="{{ $cardPrecision }}"
                                                            min="0"
                                                            name="material_allocations[{{ $matId }}][{{ $rIdx }}][allocate_qty]"
                                                            class="form-control form-control-sm lot-allocate-input"
                                                            data-material-id="{{ $matId }}"
                                                            data-field="allocate_qty"
                                                            value="{{ $allocQty !== '' ? $allocQty : '' }}"
                                                            placeholder="0.00"
                                                            {{ $rowDisabled ? 'readonly disabled' : '' }}>
                                                        <span class="input-group-text bg-light text-muted">{{ $uomLabel }}</span>
                                                    </div>
                                                    @if($isConsumedRow)
                                                        <input type="hidden" name="material_allocations[{{ $matId }}][{{ $rIdx }}][allocate_qty]" value="{{ $allocQty }}">
                                                    @endif
                                                    <div class="invalid-feedback d-block lot-error-msg" style="display: none !important;"></div>
                                                </div>

                                                <div class="lot-remove-cell text-center">
                                                    @if(!$rowDisabled)
                                                        <button type="button"
                                                            class="btn btn-danger btn-remove-lot remove-lot-row-btn"
                                                            title="Remove lot row"
                                                            data-material-id="{{ $matId }}">
                                                            <i class="bi bi-x-lg"></i>
                                                        </button>
                                                    @else
                                                        <span class="text-muted small"><i class="bi bi-lock"></i></span>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>

                                    @if($isEditableInProgress && $card['multiple_lot_support'])
                                        <div class="px-3 py-2 bg-light border-top d-flex justify-content-between align-items-center">
                                            <button type="button"
                                                class="btn btn-outline-primary btn-sm add-lot-row-btn"
                                                data-material-id="{{ $matId }}">
                                                <i class="bi bi-plus-lg me-1"></i> Add Another Lot
                                            </button>
                                            <small class="text-muted">Multiple lots can be combined to fulfill the required quantity.</small>
                                        </div>
                                    @endif
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="p-4 text-center bg-light rounded border text-muted">
                            No input materials defined for this stage in Recipe Step 5.
                        </div>
                    @endif
                </div>

                <!-- 2. Process Parameters & Parameter Readings (Section C) -->
                <div class="mb-4" id="section-c">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                        <div>
                            <h6 class="fw-bold text-dark mb-0"><i class="bi bi-speedometer2 text-success me-2"></i>Process Parameters</h6>
                            <small class="text-muted">Enter observed readings against standard specification ranges.</small>
                        </div>
                    </div>

                    <div class="card border rounded-3 overflow-hidden mb-3">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Parameter</th>
                                        <th>Standard Range</th>
                                        <th style="min-width: 210px;">Enter Value</th>
                                        <th>Mandatory</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse(($activeExecution->parameterLogs ?? $activeExecution->parameters ?? []) as $idx => $pLog)
                                    @php
                                        $isParamMandatory = (bool) ($pLog->recipeParameter?->is_mandatory ?? false);
                                        $minDisplay = ($pLog->min_value !== null && $pLog->min_value !== '') ? (is_numeric($pLog->min_value) ? number_format((float) $pLog->min_value, 2) : $pLog->min_value) : '*';
                                        $maxDisplay = ($pLog->max_value !== null && $pLog->max_value !== '') ? (is_numeric($pLog->max_value) ? number_format((float) $pLog->max_value, 2) : $pLog->max_value) : '*';
                                        $paramUom = $pLog->uom ?? '';
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="fw-semibold text-dark">{{ $pLog->parameter_name ?? $pLog->recipeParameter->parameter->name ?? 'Parameter' }}</div>
                                            @if($paramUom)
                                                <small class="text-muted">Unit: {{ $paramUom }}</small>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="std-range-pill">{{ $minDisplay }} - {{ $maxDisplay }}</span>
                                        </td>
                                        <td>
                                            <input type="hidden" name="parameters[{{ $idx }}][id]" value="{{ $pLog->id }}">
                                            <div class="input-group input-group-sm">
                                                <input type="text"
                                                    name="parameters[{{ $idx }}][actual_value]"
                                                    class="form-control form-control-sm param-value-input"
                                                    data-param-id="{{ $pLog->id }}"
                                                    value="{{ $pLog->actual_value }}"
                                                    placeholder="Enter Value"
                                                    {{ $isReadOnlyStage ? 'readonly disabled' : '' }}>
                                                @if($paramUom)
                                                    <span class="input-group-text bg-light text-muted">{{ $paramUom }}</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            @if($isParamMandatory)
                                                <span class="badge bg-danger">Required</span>
                                            @else
                                                <span class="badge bg-secondary">Optional</span>
                                            @endif
                                        </td>
                                        <td id="param-status-{{ $pLog->id }}">
                                            @if($pLog->actual_value !== null && $pLog->actual_value !== '' && $pLog->is_within_range)
                                                <span class="badge bg-success">Within Spec</span>
                                            @elseif($pLog->actual_value !== null && $pLog->actual_value !== '' && !$pLog->is_within_range)
                                                <span class="badge bg-danger">Out of Range ({{ $pLog->actual_value }})</span>
                                            @else
                                                <span class="badge bg-secondary">Pending</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @empty
                                    <tr><td colspan="5" class="text-center py-3 text-muted">No parameters configured for this stage in Recipe Step 4.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($isEditableInProgress && ($activeExecution->parameterLogs ?? $activeExecution->parameters ?? collect())->count() > 0)
                            <div class="px-3 py-2 bg-light border-top d-flex justify-content-end">
                                <button type="button" id="addReadingBtn" class="btn btn-primary btn-sm">
                                    <i class="bi bi-plus-lg me-1"></i> Add Reading
                                </button>
                            </div>
                        @endif
                    </div>

                    <!-- Parameter Readings Summary / Log -->
                    @if(($activeExecution->parameterLogs ?? $activeExecution->parameters ?? collect())->count() > 0)
                    <div class="card border rounded-3 overflow-hidden">
                        <div class="card-header bg-light py-2 px-3">
                            <span class="fw-bold small text-uppercase text-secondary">Parameter Readings</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0" id="parameterReadingsTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Parameter</th>
                                        <th>Latest Reading</th>
                                        <th>Logged Readings History</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach(($activeExecution->parameterLogs ?? $activeExecution->parameters ?? []) as $pLog)
                                    @php
                                        $minDisp = ($pLog->min_value !== null && $pLog->min_value !== '') ? (is_numeric($pLog->min_value) ? number_format((float) $pLog->min_value, 2) : $pLog->min_value) : '*';
                                        $maxDisp = ($pLog->max_value !== null && $pLog->max_value !== '') ? (is_numeric($pLog->max_value) ? number_format((float) $pLog->max_value, 2) : $pLog->max_value) : '*';
                                        $history = is_array($pLog->reading_history) ? $pLog->reading_history : [];
                                    @endphp
                                    <tr id="reading-summary-row-{{ $pLog->id }}">
                                        <td>
                                            <div class="fw-semibold text-dark">{{ $pLog->parameter_name ?? $pLog->recipeParameter->parameter->name ?? 'Parameter' }}</div>
                                            <small class="text-muted">Std : {{ $minDisp }} - {{ $maxDisp }} {{ $pLog->uom ?? '' }}</small>
                                        </td>
                                        <td data-latest-reading="{{ $pLog->id }}">
                                            @if($pLog->actual_value !== null && $pLog->actual_value !== '')
                                                <span class="fw-bold {{ $pLog->is_within_range ? 'text-success' : 'text-danger' }}">
                                                    {{ $pLog->actual_value }} {{ $pLog->uom ?? '' }}
                                                </span>
                                                @if($pLog->entered_at)
                                                    <small class="text-muted d-block">{{ $pLog->entered_at->format('d-m-Y H:i') }}</small>
                                                @endif
                                            @else
                                                <span class="text-muted small">Not recorded</span>
                                            @endif
                                        </td>
                                        <td data-reading-history="{{ $pLog->id }}">
                                            @if(!empty($history))
                                                <div class="d-flex flex-wrap gap-1">
                                                    @foreach($history as $hItem)
                                                        <span class="badge {{ !empty($hItem['is_within_range']) ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle' }}">
                                                            {{ $hItem['value'] ?? '-' }} ({{ $hItem['entered_at'] ?? '' }})
                                                        </span>
                                                    @endforeach
                                                </div>
                                            @else
                                                <span class="text-muted small">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @endif
                </div>

                <!-- 3. Line Clearance & Equipment Log (Section A) -->
                <div class="mb-4 p-3 bg-light rounded-3 border" id="section-a">
                    <h6 class="fw-bold text-dark mb-3"><i class="bi bi-gear-wide-connected text-success me-2"></i>Section A: Line Clearance &amp; Equipment Log</h6>
                    <div class="row g-3">
                        @php
                            $isEquipmentMandatory = $activeExecution->stage ? (bool) ($activeExecution->stage->equipment_mandatory ?? true) : true;
                        @endphp
                        <div class="col-md-3">
                            <label class="form-label {{ $isEquipmentMandatory ? 'required' : '' }}">Vessel / Equipment</label>
                            <select name="equipment_id" class="form-select" {{ $isEquipmentMandatory ? 'required' : '' }} {{ $isReadOnlyStage ? 'disabled' : '' }}>
                                <option value="">Select Operating Vessel</option>
                                @foreach($equipments as $eq)
                                    <option value="{{ $eq->id }}" {{ $activeExecution->equipment_id == $eq->id ? 'selected' : '' }}>{{ $eq->name }} ({{ $eq->category ?? $eq->equipment_type }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Line Clearance Performed By</label>
                            <input type="text" name="line_clearance_by" class="form-control" value="{{ $activeExecution->line_clearance_by ?? auth()->user()->name }}" placeholder="Operator name" {{ $isReadOnlyStage ? 'readonly disabled' : '' }}>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Actual Hold Time (Minutes)</label>
                            <input type="number" min="0" name="actual_hold_time_minutes" class="form-control" value="{{ $activeExecution->actual_hold_time_minutes ?? '' }}" placeholder="e.g. 30" {{ $isReadOnlyStage ? 'readonly disabled' : '' }}>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Cleanliness Verification</label>
                            <div class="form-check form-switch mt-2">
                                <input class="form-check-input" type="checkbox" name="is_clean" value="1" id="isClean" {{ $activeExecution->line_clearance_done ? 'checked' : '' }} {{ $isReadOnlyStage ? 'disabled' : '' }}>
                                <label class="form-check-label" for="isClean">Vessel Clean &amp; Free of Prior Product</label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4. Process Activities & Execution Timings (Section B) -->
                @if(($activeExecution->activities ?? collect())->count() > 0)
                <div class="mb-4" id="section-b">
                    <h6 class="fw-bold text-dark mb-3"><i class="bi bi-activity text-success me-2"></i>Section B: Process Activities &amp; Execution Timings</h6>
                    <div class="card border rounded-3 overflow-hidden">
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Seq</th>
                                        <th>Activity Name</th>
                                        <th>Mandatory</th>
                                        <th>Start Date &amp; Time</th>
                                        <th>End Date &amp; Time</th>
                                        <th>Operator</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($activeExecution->activities as $aIdx => $actExec)
                                    <tr>
                                        <td>{{ $actExec->sequence_no }}</td>
                                        <td class="fw-semibold">{{ $actExec->activity_name }}</td>
                                        <td>
                                            @if($actExec->recipeStageActivity?->is_mandatory)
                                                <span class="badge bg-danger-subtle text-danger">Mandatory</span>
                                            @else
                                                <span class="badge bg-light text-muted border">Optional</span>
                                            @endif
                                        </td>
                                        <td>
                                            <input type="hidden" name="activities[{{ $actExec->id }}][id]" value="{{ $actExec->id }}">
                                            <input type="datetime-local" name="activities[{{ $actExec->id }}][start_datetime]"
                                                class="form-control form-control-sm"
                                                value="{{ $actExec->start_datetime ? \Carbon\Carbon::parse($actExec->start_datetime)->format('Y-m-d\TH:i') : '' }}"
                                                {{ $isReadOnlyStage ? 'readonly disabled' : '' }}>
                                        </td>
                                        <td>
                                            <input type="datetime-local" name="activities[{{ $actExec->id }}][end_datetime]"
                                                class="form-control form-control-sm"
                                                value="{{ $actExec->end_datetime ? \Carbon\Carbon::parse($actExec->end_datetime)->format('Y-m-d\TH:i') : '' }}"
                                                {{ $isReadOnlyStage ? 'readonly disabled' : '' }}>
                                        </td>
                                        <td>
                                            <input type="text" name="activities[{{ $actExec->id }}][operator_name]"
                                                class="form-control form-control-sm"
                                                value="{{ $actExec->operator_name ?? '' }}" placeholder="Operator"
                                                {{ $isReadOnlyStage ? 'readonly disabled' : '' }}>
                                        </td>
                                        <td id="activity-status-{{ $actExec->id }}">
                                            <x-status-badge :status="$actExec->status" />
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                @endif

                <!-- 5. Output Materials (Section E) -->
                <div class="mb-4 p-3 bg-light rounded-3 border" id="section-e">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                        <div>
                            <h6 class="fw-bold text-dark mb-0"><i class="bi bi-droplet-half text-success me-2"></i>Output Materials</h6>
                            <small class="text-muted">Record actual output quantities produced during this stage.</small>
                        </div>
                    </div>

                    @if(!empty($outputMaterialRows))
                        <div class="card border rounded-3 overflow-hidden bg-white">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Output Material</th>
                                            <th>Type</th>
                                            <th>Planned Qty</th>
                                            <th style="width: 240px;">Actual Produced Qty</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($outputMaterialRows as $oIdx => $outRow)
                                        <tr>
                                            <td class="fw-semibold text-dark">
                                                {{ $outRow['output_name'] }}
                                                @if($outRow['is_mandatory'])
                                                    <span class="badge bg-danger-subtle text-danger ms-1">Required</span>
                                                @endif
                                            </td>
                                            <td><span class="badge bg-light text-dark border">{{ $outRow['output_type'] }}</span></td>
                                            <td class="text-muted">{{ number_format((float) $outRow['planned_qty'], 2) }} {{ $outRow['uom_label'] }}</td>
                                            <td>
                                                <input type="hidden" name="stage_outputs[{{ $oIdx }}][id]" value="{{ $outRow['id'] }}">
                                                <input type="hidden" name="stage_outputs[{{ $oIdx }}][output_type]" value="{{ $outRow['output_type'] }}">
                                                <input type="hidden" name="stage_outputs[{{ $oIdx }}][material_id]" value="{{ $outRow['material_id'] }}">
                                                <input type="hidden" name="stage_outputs[{{ $oIdx }}][product_id]" value="{{ $outRow['product_id'] }}">
                                                <input type="hidden" name="stage_outputs[{{ $oIdx }}][output_name]" value="{{ $outRow['output_name'] }}">
                                                <input type="hidden" name="stage_outputs[{{ $oIdx }}][uom_id]" value="{{ $outRow['uom_id'] }}">
                                                <input type="hidden" name="stage_outputs[{{ $oIdx }}][destination_warehouse_id]" value="{{ $outRow['destination_warehouse_id'] }}">
                                                <input type="hidden" name="stage_outputs[{{ $oIdx }}][qc_required]" value="{{ $outRow['qc_required'] ? 1 : 0 }}">
                                                <div class="input-group input-group-sm">
                                                    @php $outPrec = (int) (($execUomPrecisions[$outRow['uom_id'] ?? 0] ?? null) ?? \App\Models\Uom::where('id', $outRow['uom_id'] ?? 0)->value('decimal_precision') ?? 3); @endphp
                                                    <input type="number" step="{{ \App\Models\Uom::stepForPrecision($outPrec) }}" data-fixed-uom-precision="{{ $outPrec }}" min="0"
                                                        name="stage_outputs[{{ $oIdx }}][actual_qty]"
                                                        class="form-control form-control-sm"
                                                        value="{{ $outRow['actual_qty'] !== null ? $outRow['actual_qty'] : '' }}"
                                                        placeholder="0.00"
                                                        {{ $isReadOnlyStage ? 'readonly disabled' : '' }}>
                                                    <span class="input-group-text bg-light text-muted">{{ $outRow['uom_label'] }}</span>
                                                </div>
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @else
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Stage Intermediate Output Qty</label>
                                <input type="number" step="0.001" min="0" name="output_quantity" class="form-control" value="{{ $activeExecution->output_quantity ?? 0 }}" {{ $isReadOnlyStage ? 'readonly disabled' : '' }}>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Solvent Recovered (Litres)</label>
                                <input type="number" step="0.001" min="0" name="solvent_recovered_qty" class="form-control" value="{{ $activeExecution->solvent_recovered_qty ?? 0 }}" {{ $isReadOnlyStage ? 'readonly disabled' : '' }}>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Solid Waste / Spent Herb (KG)</label>
                                <input type="number" step="0.001" min="0" name="spent_herb_qty" class="form-control" value="{{ $activeExecution->spent_herb_qty ?? 0 }}" {{ $isReadOnlyStage ? 'readonly disabled' : '' }}>
                            </div>
                        </div>
                    @endif
                </div>

                <!-- 6. Stage Remarks -->
                <div class="mb-4" id="section-remarks">
                    <label class="form-label">Stage Remarks</label>
                    <textarea name="supervisor_remarks" rows="3" class="form-control" placeholder="Enter overall remarks for this stage..." {{ $isReadOnlyStage ? 'readonly disabled' : '' }}>{{ $activeExecution->supervisor_remarks }}</textarea>
                </div>

                <!-- Sticky Footer Action Bar -->
                <div class="exec-action-bar d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div id="autoSaveStatus" class="small text-muted">
                        @if($isReadOnlyStage)
                            <i class="bi bi-lock me-1"></i>
                            @if($activeExecution->status === 'QC Pending')
                                Read-only: Stage submitted to QC Pending.
                            @elseif(in_array($activeExecution->status, ['Completed', 'Approved'], true))
                                Read-only: Stage is {{ $activeExecution->status }}.
                            @elseif($isActiveLocked)
                                Read-only: Stage is locked.
                            @else
                                Read-only: Stage status is {{ $activeExecution->status }}.
                            @endif
                        @else
                            <i class="bi bi-cloud-check text-success me-1"></i> Auto-save enabled
                        @endif
                    </div>

                    @if($isEditableInProgress)
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <a href="{{ route('production.batches.show', $batch) }}" class="btn btn-outline-secondary">
                                Cancel
                            </a>
                            <button type="button" id="saveDraftBtn" class="btn btn-warning text-dark fw-semibold px-3">
                                <i class="bi bi-save me-1"></i> Save Draft
                            </button>
                            <button type="button" id="completeStageBtn" class="btn btn-primary-sattva px-4">
                                <i class="bi bi-check2-circle me-1"></i> Submit Stage
                            </button>
                        </div>
                    @else
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            @if($nextStageExec && in_array($activeExecution->status, ['Completed', 'Approved', 'Skipped'], true))
                                <a href="{{ route('production.execution.show', ['batch' => $batch->id, 'stage_execution_id' => $nextStageExec->id]) }}"
                                    class="btn btn-primary-sattva">
                                    <i class="bi bi-arrow-right-circle me-1"></i> Go to Seq {{ $nextStageExec->sequence_no }}: {{ $nextStageExec->stage_name }}
                                </a>
                            @endif
                            <button type="button"
                                id="completeStageBtn"
                                class="btn btn-secondary disabled opacity-75"
                                disabled>
                                <i class="bi bi-lock me-1"></i>
                                @if($activeExecution->status === 'QC Pending')
                                    Submitted (QC Pending)
                                @elseif(in_array($activeExecution->status, ['Completed', 'Approved'], true))
                                    Stage {{ $activeExecution->status }}
                                @elseif($activeExecution->status === 'Rework Required')
                                    Rework Required (Execute New Rework)
                                @else
                                    Submit Disabled ({{ $activeExecution->status }})
                                @endif
                            </button>
                        </div>
                    @endif
                </div>
            </form>
        </div>
    </div>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('stageExecutionForm');
    if (!form) return;

    const isReadOnly = form.dataset.readonly === '1';
    const saveUrl = form.dataset.saveUrl;
    const completeUrl = form.dataset.completeUrl;
    const lotsUrl = form.dataset.lotsUrl;
    const statusEl = document.getElementById('autoSaveStatus');
    const saveDraftBtn = document.getElementById('saveDraftBtn');
    const completeBtn = document.getElementById('completeStageBtn');
    const addReadingBtn = document.getElementById('addReadingBtn');
    const checklistBody = document.getElementById('stageChecklistCardBody');
    const checklistCard = document.getElementById('stageCompletionChecklistCard');

    const lotsCatalog = @json($availableLotsByMaterial);

    let debounceTimer = null;
    let isSaving = false;
    let isCompleting = false;
    let pendingResave = false;

    function formatQty(val) {
        const num = Number(val);
        if (isNaN(num)) return '0';
        return parseFloat(num.toFixed(4)).toString();
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function scrollAndHighlightSection(selector) {
        if (!selector) return;
        const target = document.querySelector(selector);
        if (!target) return;
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        target.classList.remove('sattva-highlight-pulse');
        void target.offsetWidth;
        target.classList.add('sattva-highlight-pulse');
        const focusable = target.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
        if (focusable) {
            setTimeout(() => focusable.focus({ preventScroll: true }), 350);
        }
    }

    document.addEventListener('click', function (e) {
        const link = e.target.closest('.goto-section-link');
        if (!link) return;
        e.preventDefault();
        scrollAndHighlightSection(link.dataset.targetAnchor || link.getAttribute('href'));
    });

    // Re-index input names cleanly for a material card after row add/remove
    function reindexMaterialRows(materialId) {
        const container = document.querySelector('[data-lot-rows="' + materialId + '"]');
        if (!container) return;
        const rows = container.querySelectorAll('[data-lot-row]');
        rows.forEach(function (row, idx) {
            row.dataset.rowIndex = idx;
            row.querySelectorAll('[data-field]').forEach(function (el) {
                const field = el.dataset.field;
                el.name = 'material_allocations[' + materialId + '][' + idx + '][' + field + ']';
            });
        });
    }

    // Prevent picking the exact same lot twice inside the same material card & update totals/validation
    function refreshMaterialCardState(materialId) {
        const card = document.querySelector('[data-material-card="' + materialId + '"]');
        if (!card) return;
        const uom = card.dataset.uom || '';
        const rows = Array.from(card.querySelectorAll('[data-lot-row]'));

        // Gather selected lots in editable rows so sibling dropdowns prevent duplicates
        const selectedLotIds = rows
            .map(r => r.querySelector('.lot-select')?.value || '')
            .filter(v => v !== '');

        let totalAllocated = 0;
        let hasError = false;

        // Track aggregate requested qty per lot across rows
        const requestedPerLot = {};
        rows.forEach(function (row) {
            const select = row.querySelector('.lot-select');
            const input = row.querySelector('.lot-allocate-input');
            const lotId = select ? select.value : '';
            const qty = input && input.value !== '' ? parseFloat(input.value) : 0;
            if (lotId && !isNaN(qty) && qty > 0) {
                requestedPerLot[lotId] = (requestedPerLot[lotId] || 0) + qty;
            }
        });

        rows.forEach(function (row) {
            const select = row.querySelector('.lot-select');
            const availDisplay = row.querySelector('.lot-available-display');
            const remHint = row.querySelector('.lot-remaining-hint');
            const input = row.querySelector('.lot-allocate-input');
            const errBox = row.querySelector('.lot-error-msg');
            const currentVal = select ? select.value : '';

            // Disable duplicate lots in sibling dropdowns
            if (select && !select.disabled) {
                Array.from(select.options).forEach(function (opt) {
                    if (!opt.value) return;
                    const usedElsewhere = selectedLotIds.includes(opt.value) && opt.value !== currentVal;
                    opt.disabled = usedElsewhere;
                });
            }

            let lotAvail = null;
            if (select && currentVal) {
                const selectedOpt = select.options[select.selectedIndex];
                if (selectedOpt && selectedOpt.dataset.available !== undefined) {
                    lotAvail = parseFloat(selectedOpt.dataset.available);
                    if (availDisplay) {
                        availDisplay.value = selectedOpt.dataset.availableFormatted || formatQty(lotAvail);
                    }
                }
            } else {
                if (availDisplay) availDisplay.value = '';
            }

            const qtyVal = input && input.value !== '' ? parseFloat(input.value) : 0;
            if (!isNaN(qtyVal) && qtyVal > 0) {
                totalAllocated += qtyVal;
            }

            let rowError = '';
            if (input && input.value !== '' && (isNaN(qtyVal) || qtyVal < 0)) {
                rowError = 'Allocation quantity cannot be negative.';
            } else if (lotAvail !== null && currentVal && (requestedPerLot[currentVal] || 0) > lotAvail) {
                rowError = 'Insufficient stock. Available quantity: ' + formatQty(lotAvail) + (uom ? ' ' + uom : '') + '.';
            }

            if (remHint) {
                if (lotAvail !== null && currentVal && !rowError && qtyVal > 0) {
                    const remaining = Math.max(0, lotAvail - (requestedPerLot[currentVal] || 0));
                    remHint.textContent = 'Remaining after allocation: ' + formatQty(remaining) + ' ' + uom;
                    remHint.className = 'text-success d-block mt-1 lot-remaining-hint';
                } else if (lotAvail !== null && currentVal) {
                    const opt = select.options[select.selectedIndex];
                    const exp = opt?.dataset.expiry;
                    remHint.textContent = exp ? ('Exp: ' + exp) : '';
                    remHint.className = 'text-muted d-block mt-1 lot-remaining-hint';
                } else {
                    remHint.textContent = '';
                }
            }

            if (input && errBox) {
                if (rowError) {
                    hasError = true;
                    input.classList.add('is-invalid');
                    errBox.textContent = rowError;
                    errBox.style.removeProperty('display');
                    errBox.classList.add('d-block');
                } else {
                    input.classList.remove('is-invalid');
                    errBox.textContent = '';
                    errBox.style.setProperty('display', 'none', 'important');
                    errBox.classList.remove('d-block');
                }
            }
        });

        const totalEl = card.querySelector('[data-material-total="' + materialId + '"]');
        const badgeEl = card.querySelector('[data-material-total-badge="' + materialId + '"]');
        if (totalEl) {
            totalEl.textContent = totalAllocated.toFixed(2);
        }
        if (badgeEl) {
            badgeEl.classList.remove('bg-success-subtle', 'text-success', 'border-success-subtle', 'bg-danger-subtle', 'text-danger', 'border-danger-subtle', 'bg-light', 'text-dark');
            if (hasError) {
                badgeEl.classList.add('bg-danger-subtle', 'text-danger', 'border-danger-subtle');
            } else if (totalAllocated > 0) {
                badgeEl.classList.add('bg-success-subtle', 'text-success', 'border-success-subtle');
            } else {
                badgeEl.classList.add('bg-light', 'text-dark');
            }
        }
    }

    function validateAllMaterialCardsClientSide() {
        let firstError = null;
        document.querySelectorAll('[data-material-card]').forEach(function (card) {
            const matId = card.dataset.materialCard;
            refreshMaterialCardState(matId);
            const invalidMsg = card.querySelector('.lot-allocate-input.is-invalid')?.closest('[data-lot-row]')?.querySelector('.lot-error-msg')?.textContent;
            if (!firstError && invalidMsg) {
                firstError = invalidMsg;
            }
        });
        return firstError;
    }

    function createLotRowElement(materialId) {
        const card = document.querySelector('[data-material-card="' + materialId + '"]');
        const uomLabel = card?.dataset.uom || 'kg';
        const uomId = card?.dataset.uomId || '';
        const uomPrecision = parseInt(card?.dataset.uomPrecision ?? '3', 10);
        const stepAttr = uomPrecision === 0 ? '1' : ('0.' + '0'.repeat(Math.max(0, uomPrecision - 1)) + '1');
        const lots = lotsCatalog[materialId] || [];

        let optionsHtml = '<option value="">Select lot...</option>';
        lots.forEach(function (lotOpt) {
            optionsHtml += '<option value="' + lotOpt.id + '"'
                + ' data-available="' + lotOpt.available_qty + '"'
                + ' data-available-formatted="' + escapeHtml(lotOpt.available_qty_formatted) + '"'
                + ' data-warehouse="' + escapeHtml(lotOpt.warehouse_name) + '"'
                + ' data-expiry="' + escapeHtml(lotOpt.expiry_date || '') + '">'
                + escapeHtml(lotOpt.lot_number) + ' (Avail: ' + escapeHtml(lotOpt.available_qty_formatted) + ' ' + escapeHtml(lotOpt.uom || uomLabel) + ' · ' + escapeHtml(lotOpt.warehouse_name) + ')'
                + '</option>';
        });

        const row = document.createElement('div');
        row.className = 'lot-alloc-row';
        row.setAttribute('data-lot-row', '');
        row.dataset.rowIndex = '0';
        row.dataset.consumed = '0';

        row.innerHTML = ''
            + '<input type="hidden" value="" data-field="id">'
            + '<input type="hidden" value="' + escapeHtml(materialId) + '" data-field="material_id">'
            + '<input type="hidden" value="' + escapeHtml(uomId) + '" data-field="uom_id">'
            + '<div>'
                + '<span class="lot-mobile-label">Lot No</span>'
                + '<select class="form-select form-select-sm lot-select" data-material-id="' + escapeHtml(materialId) + '" data-field="stock_lot_id">'
                    + optionsHtml
                + '</select>'
            + '</div>'
            + '<div>'
                + '<span class="lot-mobile-label">Available Qty</span>'
                + '<div class="input-group input-group-sm">'
                    + '<input type="text" class="form-control form-control-sm lot-available-display bg-light fw-semibold" value="" placeholder="-" readonly>'
                    + '<span class="input-group-text bg-light text-muted">' + escapeHtml(uomLabel) + '</span>'
                + '</div>'
                + '<small class="text-muted d-block mt-1 lot-remaining-hint"></small>'
            + '</div>'
            + '<div>'
                + '<span class="lot-mobile-label">Allocate Qty (' + escapeHtml(uomLabel) + ')</span>'
                + '<div class="input-group input-group-sm">'
                    + '<input type="number" step="' + stepAttr + '" data-fixed-uom-precision="' + uomPrecision + '" min="0" class="form-control form-control-sm lot-allocate-input" data-material-id="' + escapeHtml(materialId) + '" data-field="allocate_qty" value="" placeholder="0.00">'
                    + '<span class="input-group-text bg-light text-muted">' + escapeHtml(uomLabel) + '</span>'
                + '</div>'
                + '<div class="invalid-feedback d-block lot-error-msg" style="display: none !important;"></div>'
            + '</div>'
            + '<div class="lot-remove-cell text-center">'
                + '<button type="button" class="btn btn-danger btn-remove-lot remove-lot-row-btn" title="Remove lot row" data-material-id="' + escapeHtml(materialId) + '">'
                    + '<i class="bi bi-x-lg"></i>'
                + '</button>'
            + '</div>';

        return row;
    }

    async function fetchLiveLotsForMaterial(materialId, selectedSelectEl) {
        if (!lotsUrl || !materialId) return;
        try {
            const res = await fetch(lotsUrl + '?material_id=' + encodeURIComponent(materialId), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!res.ok) return;
            const data = await res.json();
            if (!data.success || !Array.isArray(data.lots)) return;

            lotsCatalog[materialId] = data.lots;

            // Update all editable selects for this material with fresh DB available quantities
            const card = document.querySelector('[data-material-card="' + materialId + '"]');
            if (!card) return;
            const uomLabel = card.dataset.uom || '';
            card.querySelectorAll('.lot-select').forEach(function (sel) {
                if (sel.disabled) return;
                const prevVal = sel.value;
                let html = '<option value="">Select lot...</option>';
                data.lots.forEach(function (lotOpt) {
                    const selectedAttr = (String(lotOpt.id) === String(prevVal)) ? ' selected' : '';
                    html += '<option value="' + lotOpt.id + '"'
                        + ' data-available="' + lotOpt.available_qty + '"'
                        + ' data-available-formatted="' + escapeHtml(lotOpt.available_qty_formatted) + '"'
                        + ' data-warehouse="' + escapeHtml(lotOpt.warehouse_name) + '"'
                        + ' data-expiry="' + escapeHtml(lotOpt.expiry_date || '') + '"'
                        + selectedAttr + '>'
                        + escapeHtml(lotOpt.lot_number) + ' (Avail: ' + escapeHtml(lotOpt.available_qty_formatted) + ' ' + escapeHtml(lotOpt.uom || uomLabel) + ' · ' + escapeHtml(lotOpt.warehouse_name) + ')'
                        + '</option>';
                });
                sel.innerHTML = html;
            });

            refreshMaterialCardState(materialId);
        } catch (err) {
            // Silent fallback to server-rendered catalog
        }
    }

    // Initialize state for all material cards on load
    document.querySelectorAll('[data-material-card]').forEach(function (card) {
        refreshMaterialCardState(card.dataset.materialCard);
    });

    function syncSavedConsumptionIds(rows) {
        if (!Array.isArray(rows)) return;
        const grouped = {};
        rows.forEach(function (r) {
            if (!grouped[r.material_id]) grouped[r.material_id] = [];
            grouped[r.material_id].push(r);
        });
        Object.keys(grouped).forEach(function (matId) {
            const container = document.querySelector('[data-lot-rows="' + matId + '"]');
            if (!container) return;
            const domRows = Array.from(container.querySelectorAll('[data-lot-row]'));
            grouped[matId].forEach(function (saved) {
                const match = domRows.find(function (domRow) {
                    const sel = domRow.querySelector('.lot-select');
                    return sel && String(sel.value) === String(saved.stock_lot_id);
                });
                if (match) {
                    const idInput = match.querySelector('[data-field="id"]');
                    if (idInput) idInput.value = saved.id;
                }
            });
        });
    }

    function updateFieldBadges(data) {
        if (data.parameter_statuses) {
            Object.keys(data.parameter_statuses).forEach(function (id) {
                const cell = document.getElementById('param-status-' + id);
                if (!cell) return;
                const info = data.parameter_statuses[id];
                if (info.actual_value !== null && info.actual_value !== '') {
                    if (info.is_within_range) {
                        cell.innerHTML = '<span class="badge bg-success">Within Spec</span>';
                    } else {
                        cell.innerHTML = '<span class="badge bg-danger">Out of Range (' + escapeHtml(info.actual_value) + ')</span>';
                    }
                } else {
                    cell.innerHTML = '<span class="badge bg-secondary">Pending</span>';
                }
            });
        }

        if (data.parameter_readings) {
            Object.keys(data.parameter_readings).forEach(function (id) {
                const pr = data.parameter_readings[id];
                const latestCell = document.querySelector('[data-latest-reading="' + id + '"]');
                if (latestCell) {
                    if (pr.actual_value !== null && pr.actual_value !== '') {
                        const cls = pr.is_within_range ? 'text-success' : 'text-danger';
                        latestCell.innerHTML = '<span class="fw-bold ' + cls + '">' + escapeHtml(pr.actual_value) + ' ' + escapeHtml(pr.uom || '') + '</span>';
                    } else {
                        latestCell.innerHTML = '<span class="text-muted small">Not recorded</span>';
                    }
                }
                const histCell = document.querySelector('[data-reading-history="' + id + '"]');
                if (histCell) {
                    if (Array.isArray(pr.reading_history) && pr.reading_history.length > 0) {
                        histCell.innerHTML = '<div class="d-flex flex-wrap gap-1">' + pr.reading_history.map(function (h) {
                            const badgeCls = h.is_within_range ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle';
                            return '<span class="badge ' + badgeCls + '">' + escapeHtml(h.value) + ' (' + escapeHtml(h.entered_at || '') + ')</span>';
                        }).join('') + '</div>';
                    } else {
                        histCell.innerHTML = '<span class="text-muted small">-</span>';
                    }
                }
            });
        }

        if (data.activity_statuses) {
            Object.keys(data.activity_statuses).forEach(function (id) {
                const cell = document.getElementById('activity-status-' + id);
                if (!cell) return;
                const st = data.activity_statuses[id];
                const badgeClass = st === 'Completed' ? 'badge-active' : (st === 'In Progress' ? 'badge-completed' : 'badge-pending');
                cell.innerHTML = '<span class="badge-pill ' + badgeClass + '"><span class="badge-dot"></span><span>' + escapeHtml(st) + '</span></span>';
            });
        }

        if (data.consumption_rows) {
            syncSavedConsumptionIds(data.consumption_rows);
        }

        if (data.checklist_html && checklistBody) {
            checklistBody.innerHTML = data.checklist_html;
        }

        if (data.evaluation && checklistCard) {
            checklistCard.classList.toggle('border-success', !!data.evaluation.can_complete);
            checklistCard.classList.toggle('border-warning', !data.evaluation.can_complete);
        }
    }

    async function performSaveDraft(options = {}) {
        const { explicit = false, logReading = false } = options;
        if (isReadOnly || isCompleting) return;

        const clientErr = validateAllMaterialCardsClientSide();
        if (clientErr) {
            if (statusEl) {
                statusEl.innerHTML = '<span class="text-danger fw-semibold"><i class="bi bi-exclamation-octagon me-1"></i> ' + escapeHtml(clientErr) + '</span>';
            }
            if (explicit && window.showSattvaToast) {
                window.showSattvaToast(clientErr, 'error');
            }
            return;
        }

        if (isSaving && !explicit && !logReading) {
            pendingResave = true;
            return;
        }

        isSaving = true;
        if (statusEl) {
            statusEl.innerHTML = '<span class="spinner-border spinner-border-sm text-primary me-1" role="status"></span> Saving draft...';
        }

        try {
            const formData = new FormData(form);
            if (logReading) {
                formData.append('log_reading', '1');
            }

            const res = await fetch(saveUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            });
            const data = await res.json();

            if (!res.ok || !data.success) {
                const errMsg = data.message || 'Please check input';
                if (statusEl) {
                    statusEl.innerHTML = '<span class="text-danger fw-semibold"><i class="bi bi-exclamation-triangle me-1"></i> ' + escapeHtml(errMsg) + '</span>';
                }
                if ((explicit || logReading) && window.showSattvaToast) {
                    window.showSattvaToast(errMsg, 'error');
                }
            } else {
                updateFieldBadges(data);
                if (statusEl) {
                    statusEl.innerHTML = '<span class="text-success"><i class="bi bi-check2-circle me-1"></i> Draft saved at ' + escapeHtml(data.saved_at || '') + '</span>';
                }
                if ((explicit || logReading) && window.showSattvaToast) {
                    window.showSattvaToast(data.message || 'Stage draft saved.', 'success');
                }
            }
        } catch (err) {
            if (statusEl) {
                statusEl.innerHTML = '<span class="text-warning fw-semibold"><i class="bi bi-exclamation-triangle me-1"></i> Save failed (network error)</span>';
            }
            if (explicit && window.showSattvaToast) {
                window.showSattvaToast('Failed to save draft. Please try again.', 'error');
            }
        } finally {
            isSaving = false;
            if (pendingResave) {
                pendingResave = false;
                performSaveDraft();
            }
        }
    }

    function scheduleAutoSave() {
        if (isReadOnly || isCompleting) return;
        clearTimeout(debounceTimer);
        if (statusEl) {
            statusEl.innerHTML = '<span class="text-muted"><i class="bi bi-pencil me-1"></i> Unsaved changes...</span>';
        }
        debounceTimer = setTimeout(() => performSaveDraft(), 800);
    }

    if (!isReadOnly) {
        // Lot selection, allocation input, and add/remove row handlers
        form.addEventListener('change', function (e) {
            if (e.target.classList.contains('lot-select')) {
                const matId = e.target.dataset.materialId;
                refreshMaterialCardState(matId);
                fetchLiveLotsForMaterial(matId, e.target);
                scheduleAutoSave();
                return;
            }
            if (e.target.matches('input, select, textarea')) {
                scheduleAutoSave();
            }
        });

        form.addEventListener('input', function (e) {
            if (e.target.classList.contains('lot-allocate-input')) {
                const matId = e.target.dataset.materialId;
                refreshMaterialCardState(matId);
            }
            if (e.target.matches('input, select, textarea')) {
                scheduleAutoSave();
            }
        });

        form.addEventListener('focusout', function (e) {
            if (e.target.matches('input, select, textarea')) {
                if (e.relatedTarget && (e.relatedTarget.id === 'completeStageBtn' || e.relatedTarget.id === 'saveDraftBtn' || e.relatedTarget.id === 'addReadingBtn')) {
                    return;
                }
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => performSaveDraft(), 200);
            }
        });

        form.addEventListener('click', function (e) {
            const addBtn = e.target.closest('.add-lot-row-btn');
            if (addBtn) {
                const matId = addBtn.dataset.materialId;
                const container = document.querySelector('[data-lot-rows="' + matId + '"]');
                if (!container) return;
                const newRow = createLotRowElement(matId);
                container.appendChild(newRow);
                reindexMaterialRows(matId);
                refreshMaterialCardState(matId);
                fetchLiveLotsForMaterial(matId, newRow.querySelector('.lot-select'));
                return;
            }

            const removeBtn = e.target.closest('.remove-lot-row-btn');
            if (removeBtn) {
                const matId = removeBtn.dataset.materialId;
                const container = document.querySelector('[data-lot-rows="' + matId + '"]');
                if (!container) return;
                const row = removeBtn.closest('[data-lot-row]');
                const editableRows = Array.from(container.querySelectorAll('[data-lot-row][data-consumed="0"]'));
                if (editableRows.length <= 1 && container.querySelectorAll('[data-lot-row]').length <= 1) {
                    // Reset the single remaining row cleanly
                    const idInput = row.querySelector('[data-field="id"]');
                    const sel = row.querySelector('.lot-select');
                    const qtyInput = row.querySelector('.lot-allocate-input');
                    if (idInput) idInput.value = '';
                    if (sel) sel.value = '';
                    if (qtyInput) qtyInput.value = '';
                } else if (row) {
                    row.remove();
                    reindexMaterialRows(matId);
                }
                refreshMaterialCardState(matId);
                scheduleAutoSave();
            }
        });

        if (saveDraftBtn) {
            saveDraftBtn.addEventListener('click', async function () {
                clearTimeout(debounceTimer);
                const origHtml = saveDraftBtn.innerHTML;
                saveDraftBtn.disabled = true;
                saveDraftBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving Draft...';
                try {
                    await performSaveDraft({ explicit: true });
                } finally {
                    saveDraftBtn.disabled = false;
                    saveDraftBtn.innerHTML = origHtml;
                }
            });
        }

        if (addReadingBtn) {
            addReadingBtn.addEventListener('click', async function () {
                clearTimeout(debounceTimer);
                const origHtml = addReadingBtn.innerHTML;
                addReadingBtn.disabled = true;
                addReadingBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Logging...';
                try {
                    await performSaveDraft({ explicit: true, logReading: true });
                } finally {
                    addReadingBtn.disabled = false;
                    addReadingBtn.innerHTML = origHtml;
                }
            });
        }

        if (completeBtn) {
            completeBtn.addEventListener('click', async function () {
                if (isCompleting) return;
                clearTimeout(debounceTimer);

                const clientErr = validateAllMaterialCardsClientSide();
                if (clientErr) {
                    if (statusEl) {
                        statusEl.innerHTML = '<span class="text-danger fw-semibold"><i class="bi bi-exclamation-octagon me-1"></i> ' + escapeHtml(clientErr) + '</span>';
                    }
                    if (window.showSattvaToast) {
                        window.showSattvaToast(clientErr, 'error');
                    }
                    scrollAndHighlightSection('#section-d');
                    return;
                }

                isCompleting = true;
                const origHtml = completeBtn.innerHTML;
                completeBtn.disabled = true;
                if (saveDraftBtn) saveDraftBtn.disabled = true;
                completeBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Submitting Stage...';

                try {
                    const formData = new FormData(form);
                    const res = await fetch(completeUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: formData
                    });
                    const data = await res.json();

                    if (res.ok && data.completed) {
                        if (window.showSattvaToast) {
                            window.showSattvaToast(data.message || 'Stage submitted successfully.', data.qc_pending ? 'warning' : 'success');
                        }
                        window.location.href = data.redirect_url || window.location.href;
                        return;
                    }

                    updateFieldBadges(data);
                    if (data.saved && statusEl) {
                        statusEl.innerHTML = '<span class="text-success"><i class="bi bi-check2-circle me-1"></i> Saved at ' + escapeHtml(data.saved_at || '') + '</span>';
                    } else if (data.message && statusEl) {
                        statusEl.innerHTML = '<span class="text-danger fw-semibold"><i class="bi bi-exclamation-triangle me-1"></i> ' + escapeHtml(data.message) + '</span>';
                    }

                    if (!data.saved && data.message) {
                        scrollAndHighlightSection('#section-d');
                    } else if (checklistCard) {
                        checklistCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }

                    const msg = data.message || 'Cannot submit stage yet: requirements not met';
                    if (window.showSattvaToast) {
                        window.showSattvaToast(msg, data.saved ? 'warning' : 'error');
                    }
                } catch (err) {
                    if (window.showSattvaToast) {
                        window.showSattvaToast('Failed to submit stage. Please try again.', 'error');
                    }
                } finally {
                    isCompleting = false;
                    completeBtn.disabled = false;
                    if (saveDraftBtn) saveDraftBtn.disabled = false;
                    completeBtn.innerHTML = origHtml;
                }
            });
        }
    }
});
</script>
@endsection
