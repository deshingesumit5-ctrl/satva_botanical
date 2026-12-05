@extends('layouts.app')
@section('title', 'Parameter Details — ' . $parameter->code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $parameter->name }} <span class="text-muted fs-5">({{ $parameter->code }})</span></h2>
                <p class="page-subtitle mb-0">Process parameter limits, UOM, and execution rules.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.parameters.edit', $parameter) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-pencil me-1"></i> Edit
                </a>
                <a href="{{ route('masters.parameters.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <div class="row g-3 small">
                    <div class="col-md-4"><span class="text-muted d-block">Parameter Code</span><strong>{{ $parameter->code }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Name</span><strong>{{ $parameter->name }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Status</span><x-status-badge :status="$parameter->status" /></div>
                    <div class="col-md-4"><span class="text-muted d-block">Type</span><span>{{ $parameter->parameter_type }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Default UOM</span><span>{{ $parameter->default_uom ?? '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Mandatory</span><span>{{ $parameter->is_mandatory ? 'Yes' : 'No' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Standard Range</span><span>{{ ($parameter->min_value !== null || $parameter->max_value !== null) ? (($parameter->min_value ?? 0) . ' - ' . ($parameter->max_value ?? 0)) : '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Target Value</span><span>{{ $parameter->target_value ?? '-' }}</span></div>
                    @if(!empty($parameter->options))
                        <div class="col-12"><span class="text-muted d-block">Options</span><div>{{ is_array($parameter->options) ? implode(', ', $parameter->options) : $parameter->options }}</div></div>
                    @endif
                    @if($parameter->description)
                        <div class="col-12"><span class="text-muted d-block">Description</span><div>{{ $parameter->description }}</div></div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
