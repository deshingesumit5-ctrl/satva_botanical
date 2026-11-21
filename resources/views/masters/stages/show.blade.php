@extends('layouts.app')
@section('title', 'Stage: ' . $stage->stage_name)
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <div class="d-flex align-items-center gap-2">
                <h2 class="page-title mb-0">{{ $stage->stage_name }}</h2>
                <span class="badge-status badge-status-{{ strtolower($stage->status) }}">{{ $stage->status }}</span>
            </div>
            <p class="page-subtitle">Stage Code: {{ $stage->stage_code }} | Category: {{ $stage->category }}</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('masters.stages.edit', $stage) }}" class="btn btn-primary-sattva"><i class="bi bi-pencil me-1"></i> Edit</a>
            <a href="{{ route('masters.stages.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-md-7">
            <div class="card card-sattva mb-4">
                <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Stage Configuration</h6></div>
                <div class="card-sattva-body p-4">
                    <div class="row g-3">
                        <div class="col-md-4"><label class="text-muted small">Stage Category</label><div class="fw-semibold">{{ $stage->category }}</div></div>
                        <div class="col-md-4"><label class="text-muted small">QC Required</label><div class="fw-semibold">{{ $stage->qc_available ? 'Yes' : 'No' }}</div></div>
                        <div class="col-md-4"><label class="text-muted small">Allow Multiple Entry</label><div class="fw-semibold">{{ ($stage->allow_multiple_entry ?? true) ? 'Yes' : 'No' }}</div></div>
                        <div class="col-md-4"><label class="text-muted small">Equipment Mandatory</label><div class="fw-semibold">{{ ($stage->equipment_mandatory ?? true) ? 'Yes' : 'No' }}</div></div>
                        <div class="col-md-4"><label class="text-muted small">Input Type</label><div class="fw-semibold">{{ $stage->input_type ?: '-' }}</div></div>
                        <div class="col-md-4"><label class="text-muted small">Output Type</label><div class="fw-semibold">{{ $stage->output_type ?: '-' }}</div></div>
                        <div class="col-md-4"><label class="text-muted small">Default Equipment</label><div class="fw-semibold">{{ $stage->defaultEquipment->name ?? '-' }}</div></div>
                        <div class="col-md-4"><label class="text-muted small">Default Duration</label><div class="fw-semibold">{{ $stage->default_duration ? $stage->default_duration . ' ' . $stage->duration_uom : '-' }}</div></div>
                    </div>
                    <hr class="my-3">
                    <div>
                        <label class="text-muted small">Remarks</label>
                        <p class="mb-0">{{ $stage->description ?: 'No remarks provided.' }}</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-5">
            <div class="card card-sattva mb-4">
                <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Default Stage Parameters ({{ $stage->parameters->count() }})</h6></div>
                <div class="card-sattva-body p-4">
                    @if($stage->parameters->count() > 0)
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($stage->parameters as $param)
                                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle px-3 py-2">
                                    {{ $param->name }}@if($param->uom) ({{ $param->uom }})@endif
                                </span>
                            @endforeach
                        </div>
                    @else
                        <p class="text-muted mb-0">No parameters mapped to this stage.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
