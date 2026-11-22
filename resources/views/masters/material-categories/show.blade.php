@extends('layouts.app')
@section('title', 'Material Category: ' . $materialCategory->name)
@section('content')
    <div class="container-fluid px-0" style="max-width: 780px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">{{ $materialCategory->name }} ({{ $materialCategory->code }})</h2>
                <p class="page-subtitle">Path: {{ $materialCategory->full_path }}</p>
            </div>
            <a href="{{ route('masters.material-categories.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><small class="text-muted d-block">Category Name</small><strong>{{ $materialCategory->name }}</strong></div>
                    <div class="col-md-6"><small class="text-muted d-block">Category Code</small><span class="badge bg-light text-dark border">{{ $materialCategory->code }}</span></div>
                    <div class="col-md-6"><small class="text-muted d-block">Parent Category</small><strong>{{ $materialCategory->parent ? $materialCategory->parent->full_path : '-' }}</strong></div>
                    <div class="col-md-6"><small class="text-muted d-block">Default UOM</small><strong>{{ $materialCategory->defaultUom ? $materialCategory->defaultUom->display_label : '-' }}</strong></div>
                    <div class="col-md-6"><small class="text-muted d-block">Status</small><span class="badge-status badge-status-{{ strtolower($materialCategory->status) }}">{{ $materialCategory->status }}</span></div>
                    <div class="col-12"><small class="text-muted d-block">Description</small><div>{{ $materialCategory->description ?: '-' }}</div></div>
                </div>

                <h6 class="fw-bold mb-2">Applicability Flags</h6>
                <div class="row g-2 mb-3">
                    @foreach(\App\Models\MaterialCategory::FLAG_FIELDS as $field => $label)
                        <div class="col-md-6 d-flex justify-content-between border rounded p-2 bg-light">
                            <span class="small">{{ $label }}</span>
                            @if($materialCategory->{$field})
                                <span class="badge bg-success-subtle text-success border border-success-subtle">Yes</span>
                            @else
                                <span class="badge bg-secondary-subtle text-secondary">No</span>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div>
                    <small class="text-muted d-block">Usage Status</small>
                    @if(!empty($usage))
                        <div class="alert alert-warning py-2 mb-0 small">
                            @foreach($usage as $source => $count)
                                <span class="badge bg-warning-subtle text-warning-emphasis border me-1">{{ $source }}: {{ $count }}</span>
                            @endforeach
                        </div>
                    @else
                        <span class="text-muted small">Unused (eligible for soft delete)</span>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
