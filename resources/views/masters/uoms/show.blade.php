@extends('layouts.app')
@section('title', 'UOM Details: ' . $uom->uom_name)
@section('content')
    <div class="container-fluid px-0" style="max-width: 720px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">{{ $uom->uom_code }} - {{ $uom->uom_name }}</h2>
                <p class="page-subtitle">Unit of Measurement specification & dependency summary.</p>
            </div>
            <a href="{{ route('masters.uoms.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="text-muted small">UOM Name</label>
                        <div class="fw-semibold">{{ $uom->uom_name }}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="text-muted small">UOM Code</label>
                        <div><span class="badge bg-light text-dark border">{{ $uom->uom_code }}</span></div>
                    </div>
                    <div class="col-md-6">
                        <label class="text-muted small">UOM Type</label>
                        <div class="fw-semibold">{{ $uom->resolved_uom_type }}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="text-muted small">Decimal Precision</label>
                        <div class="fw-semibold">{{ \App\Models\Uom::PRECISION_OPTIONS[(int) $uom->decimal_precision] ?? $uom->decimal_precision }}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="text-muted small">Unit Eligibility</label>
                        <div class="fw-semibold">{{ $uom->is_stock_unit ? 'Stock Unit' : 'Process Unit' }}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="text-muted small">Status</label>
                        <div><span class="badge-status badge-status-{{ strtolower($uom->status) }}">{{ $uom->status }}</span></div>
                    </div>
                    <div class="col-12">
                        <label class="text-muted small">Description</label>
                        <div class="fw-semibold">{{ $uom->description ?: '-' }}</div>
                    </div>
                    <div class="col-12">
                        <label class="text-muted small">Usage Status</label>
                        @if(!empty($usage))
                            <div class="alert alert-warning py-2 mb-0 small">
                                In use by:
                                @foreach($usage as $source => $count)
                                    <span class="badge bg-warning-subtle text-warning-emphasis border me-1">{{ $source }}: {{ $count }}</span>
                                @endforeach
                            </div>
                        @else
                            <div class="text-muted small">Unused (eligible for soft delete)</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
