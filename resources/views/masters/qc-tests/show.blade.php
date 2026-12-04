@extends('layouts.app')
@section('title', 'QC Test Details — ' . ($qcTest->code ?? $qcTest->test_code))
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $qcTest->name }} <span class="text-muted fs-5">({{ $qcTest->code }})</span></h2>
                <p class="page-subtitle mb-0">QC test specifications, result type, and testing method.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.qc-tests.edit', $qcTest) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-pencil me-1"></i> Edit
                </a>
                <a href="{{ route('masters.qc-tests.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <div class="row g-3 small">
                    <div class="col-md-4"><span class="text-muted d-block">Test Code</span><strong>{{ $qcTest->code }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Test Name</span><strong>{{ $qcTest->name }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Status</span><x-status-badge :status="$qcTest->status" /></div>
                    <div class="col-md-4"><span class="text-muted d-block">Test Category</span><span>{{ $qcTest->test_type ?: '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Result Type</span><span>{{ $qcTest->result_type ?: '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Test Method</span><span>{{ $qcTest->test_method ?? 'In-House' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Standard Specification</span><span>{{ ($qcTest->standard_min !== null || $qcTest->standard_max !== null) ? (($qcTest->standard_min ?? 'Min') . ' to ' . ($qcTest->standard_max ?? 'Max')) : 'Descriptive' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">UOM</span><span>{{ $qcTest->uom ?: '-' }}</span></div>
                </div>
            </div>
        </div>
    </div>
@endsection
