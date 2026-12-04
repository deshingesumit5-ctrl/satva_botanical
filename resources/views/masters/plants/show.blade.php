@extends('layouts.app')
@section('title', 'Plant Details — ' . $plant->code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $plant->name }} <span class="text-muted fs-5">({{ $plant->code }})</span></h2>
                <p class="page-subtitle mb-0">Plant facility details, state registration, and linked units.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.plants.edit', $plant) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-pencil me-1"></i> Edit
                </a>
                <a href="{{ route('masters.plants.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <div class="row g-3 small">
                    <div class="col-md-4"><span class="text-muted d-block">Plant Code</span><strong>{{ $plant->code }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Plant Name</span><strong>{{ $plant->name }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Status</span><x-status-badge :status="$plant->status" /></div>
                    <div class="col-md-4"><span class="text-muted d-block">GSTIN</span><code>{{ $plant->gstin ?: '-' }}</code></div>
                    <div class="col-md-4"><span class="text-muted d-block">State</span><span>{{ $plant->stateMaster?->display_label ?? '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Contact / Email</span><span>{{ $plant->contact ?: '-' }} @if($plant->email) / {{ $plant->email }} @endif</span></div>
                    <div class="col-12"><span class="text-muted d-block">Address</span><div>{{ $plant->address ?: '-' }}</div></div>
                    <div class="col-md-6"><span class="text-muted d-block">Departments</span><strong>{{ $plant->departments->count() }}</strong></div>
                    <div class="col-md-6"><span class="text-muted d-block">Warehouses</span><strong>{{ $plant->warehouses->count() }}</strong></div>
                </div>
            </div>
        </div>
    </div>
@endsection
