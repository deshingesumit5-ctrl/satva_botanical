@extends('layouts.app')
@section('title', 'Department Details — ' . $department->code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $department->name }} <span class="text-muted fs-5">({{ $department->code }})</span></h2>
                <p class="page-subtitle mb-0">Department hierarchy, plant assignment, and department head.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.departments.edit', $department) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-pencil me-1"></i> Edit
                </a>
                <a href="{{ route('masters.departments.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <div class="row g-3 small">
                    <div class="col-md-4"><span class="text-muted d-block">Code</span><strong>{{ $department->code }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Department Name</span><strong>{{ $department->name }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Status</span><x-status-badge :status="$department->status" /></div>
                    <div class="col-md-4"><span class="text-muted d-block">Plant</span><span>{{ $department->plant?->name ?? 'All Plants' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Department Head</span><span>{{ $department->department_head ?: '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Assigned Users</span><strong>{{ $department->users->count() }}</strong></div>
                    @if($department->description)
                        <div class="col-12"><span class="text-muted d-block">Description</span><div>{{ $department->description }}</div></div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
